# Scheduler and Background Job Policy

Status: Proposed
Version: 1.0

---

# Purpose

本書は、StageArtの時刻指定処理・非同期処理・定期保守処理を、WordPressおよびWP-Cronから独立させるための共通方針を定義する。

StageArtは独立したApplicationとして稼働する。WordPressは必要に応じて接続する外部Platform / Integrationの一つであり、StageArtの起動、業務処理、定期実行の成立条件にしない。

StageArtの定期実行には、サーバーOSが提供するSystem Cron等からStageArtのCLI Workerを起動する方式を採用する。WP-CronをStageArtのSchedulerとして利用しない。

本書は設計方針であり、既存コードの置換・DB変更・運用環境設定は別の実装段階で行う。

---

# 1. Fundamental Principles

1. 業務上の実行時刻・実行条件はStageArtが管理する。
2. Jobの登録・変更・取消・実行状態はStageArtの永続データとして管理する。
3. System CronはWorkerを起動するだけとし、業務ルールやJobの正本を持たない。
4. Application / DomainはWP-Cron、System Cron、OS、特定Queue製品へ直接依存しない。
5. WordPressが停止・未導入でも、StageArtのJob処理は実行できる。
6. Workerの停止・再起動・多重起動があっても、Jobの欠落・二重実行による業務上の重複を防止する。
7. Job QueueはBusiness Factの正本ではない。実行時には必ず現在のDomain状態を再確認する。

---

# 2. Component Responsibilities

## 2.1 Scheduler

Applicationが定義した実行要求を、指定時刻に処理されるJobとして登録・変更・取消する。

Schedulerは、実行環境を直接操作するものではなく、StageArt内のJob管理機能へのApplication Portとして提供する。

## 2.2 Job Queue

Job Queueは、実行要求と実行状態を永続化する。

Jobには少なくとも以下を保持する。

- Job ID
- Job Type
- Payload（原則としてDomain ID等の識別情報）
- Scheduled At（UTC）
- Status
- Attempt Count
- Max Attempts
- Available At（次回実行可能時刻、UTC）
- Locked Until（Worker lease、UTC）
- Idempotency Key
- Created At / Updated At
- 最終エラーの分類・記録

認証情報、パスワード、アクセストークン等の秘密情報をPayloadやログへ保存しない。

## 2.3 Background Worker

WorkerはJob Queueから実行可能なJobを取得し、対応するApplication Use Caseを呼び出す。

WorkerはBusiness Ruleを独自に実装せず、JobのPayloadを検証したうえでApplicationへ処理を委譲する。

WorkerはCLIから起動できるものとし、HTTP RequestやWeb Clientへのアクセスを実行条件にしない。

## 2.4 System Cron

System Cronは、定期的にStageArt CLI Workerを起動するための外部トリガーである。

初期運用では1分間隔を基本候補とするが、実行精度・負荷・ConoHaの実行制限を確認して最終決定する。

System Cronが停止していた時間帯のJobはQueueに残し、復旧後に期限到来済みJobを処理できる構造とする。

System Cronの設定にWordPressのアクセス、WP-Cron、WordPress Pluginの有効化を必要としない。

---

# 3. Job Lifecycle

基本状態は以下とする。

```text
PENDING
   ↓ Workerが排他的に取得
RUNNING
   ├─ 成功 → SUCCEEDED
   ├─ 一時的失敗 → RETRY_WAIT → RUNNING
   ├─ 再試行上限到達 → FAILED
   └─ 実行前の取消 → CANCELLED
```

- Job取得はDatabase Transaction / Lock等により原子的に行う。
- WorkerはLease期限を持ち、Worker停止後に期限切れとなったRUNNING Jobを回収できる。
- 複数Workerが同時起動しても、同一Jobを同時に処理しない。
- Jobの完了状態は、Application処理の結果を確認してから更新する。
- Jobの実行履歴・失敗理由・再試行回数を運用者が確認できるようにする。

---

# 4. Idempotency and Concurrency

Jobは少なくとも一回実行される可能性がある（at-least-once）ことを前提とする。

そのため、Job Handler / Application Use CaseはIdempotentに設計する。

- 同一業務対象・同一目的のJobを識別できるIdempotency Keyを持つ。
- 同一Keyの未完了Jobを無制限に重複登録しない。
- Job実行時にDomain状態を再取得し、取消済み・完了済み・条件変更済みの場合は安全にSkipまたはCancelする。
- Jobの二重実行で通知・メール・生成物・会計Fact等を重複作成しない。
- JobのロックはWorker間の排他に使い、Business Factの正当性はDomain / Database Constraintでも保証する。

---

# 5. Retry and Failure Handling

一時的な障害と、再試行しても解消しない業務エラーを区別する。

| Failure | Handling |
|---|---|
| 一時的なDB接続障害 | Retry |
| 外部API Timeout / 一時的な5xx | Retry |
| メール配信サービスの一時障害 | 配信結果を記録してRetry |
| 入力・業務状態の不正 | RetryせずFAILEDまたはSkip |
| 対象Domainが削除・取消済み | 業務ルールに従いSkip / CANCELLED |
| 最大試行回数到達 | FAILEDとして運用者の確認対象 |

Retryは段階的なBackoffを基本とする。無限Retryは行わない。

FAILED Jobは実行履歴と原因を保持し、権限を持つ運用者が原因を確認したうえで再実行できる構造を目指す。

---

# 6. Transaction Boundary

Jobの登録・取消がStageArtのDatabase内で完結する場合、業務データの変更とJob登録を同一Transactionで確定させる。

これにより、業務データだけ更新されJobが登録されない状態、またはJobだけ登録され業務データが更新されない状態を防ぐ。

外部Serviceへの送信・通知などDatabase Transactionに含められない処理は、Outbox / Delivery Record等を利用し、Commit後にWorkerが実行する。

外部送信をDatabase Transaction中に直接実行しない。

---

# 7. Time Handling

- Jobの実行時刻はUTCのInstantとして保存する。
- 業務上の日時は、対象Domainで定められたTimezoneを用いて解釈する。
- Server / PHPの既定Timezoneに依存しない。
- 日時変更・Timezone変更時には、対象Jobを再計算・再登録する。
- Worker停止中に予定時刻を過ぎたJobの扱い（即時実行、期限切れSkip等）はJob Typeごとに定義する。

---

# 8. StageArt Job Categories

## 8.1 Rehearsal Reminder

- 出欠回答期限の24時間前にJobを実行する。
- 回答期限の変更時は既存Jobを取消し、新しい期限に基づいて再登録する。
- 回答期限が前倒しされ、新しいReminder時刻が既に過ぎている場合は、既存仕様に従って即時処理する。
- 実行時点のRehearsal状態・回答期限・未回答者を再取得する。
- CANCELLED / COMPLETED、期限削除済み、送信済み等は重複送信しない。
- 受信者ごとの配信結果を管理し、失敗した配信を再試行できるようにする。

## 8.2 Participant Data Retention

既存仕様の保持期間・削除対象・Batch制限は維持し、WP-Cronから独立した定期Jobとして実行する。

- participant_events：2年経過分
- participant_invitation_sends：90日経過分。ただし各Invitationの最新送信記録は保持
- rate_limit_buckets：expires_at経過分
- participant_events / participant_invitation_sends：1回あたり最大1,000件
- rate_limit_buckets：既存の時間予算・Batch上限を維持
- rate_limit_bucketsに滞留がある場合：15分後のFollow-up Jobを1件登録し、滞留が解消するまで継続

削除条件・対象テーブル・Batch上限を本方針によって拡張しない。

## 8.3 Public Site Generation

Public Site Generation Requestは、公開サイトの生成・更新を行う非同期Jobとして扱う。

- 管理者によるGenerate要求、または公開対象情報の変更を起点に登録する。
- 公開日時の変更と公演中止は、管理者の確認（YES / NO）で省略できない必須の登録契機とする（`docs/04-DomainModel/PublicSiteGenerationPolicy.md`「Generation Trigger」）。
- Workerが生成・検証し、成功した版だけをAtomic Publishする。
- 失敗時は既存の正常な公開版を維持する。公開日時の変更・中止に伴う生成の失敗・遅延については、反映状況の管理（世代の識別、古い生成結果による上書きの防止、管理者による把握、再試行と運用者への通知）を設計要件とし、変更前の版が動作しうることを現行方式の設計上の制約とする（同Policy「Scheduled Release」）。
- 同一Organizationの未処理Requestは集約できる。
- Generation Requestの実行はBackground Workerが担当する。

ただし、情報公開日時の到来による表示・非表示の切替は、公開サイト側の生成済みPHPが、Public PageへのRequestごとに現在日時（UTC）と埋め込まれた公開日時（UTC）を比較して判断する。判定のためにStageArt Applicationへ問い合わせない。公開日時到来を検知するJobや、公開日時到来時のページ再生成は行わない。

## 8.4 Future Scheduled Delivery

公演終了後のアンケート依頼メール等、将来の指定日時に実行する機能は、実装時にJob Typeと期限到来後のCatch-up Policyを定義してSchedulerへ登録する。

現時点で未実装の業務を、実装済みとして扱わない。

---

# 9. Processing That Does Not Require a Scheduled Job

以下は、単に時刻が到来したという理由だけでJobを登録しない。

- Public Pageの公開日時・情報公開日時に応じた表示切替
- APIアクセス時に判定できるToken / Invitation等の有効期限
- Request時点で算出できる集計・一覧・状態表示

公開日時・有効期限はDomainのBusiness Dataとして保持し、必要なRequest時点で判定する。Public Pageの公開日時は生成時に公開サイトの成果物へ埋め込み、公開サイト側で判定する（§8.3）。

なお、期限切れデータの物理削除等、データ保守が必要な場合はRetention Jobの対象とする。

---

# 10. Operational Jobs Outside the Application Queue

Database Backup、File Backup、Replication等のInfrastructure運用処理は、StageArtの業務Job Queueとは分離する。

これらはHosting / Operations側のSystem CronまたはBackup Serviceで実行し、StageArtのBusiness Jobと同じRetry・実行権限・監視ルールへ無理に統合しない。

---

# 11. Current Implementation Inventory

2026-11-30時点の `feature/user-account-identity` には、次のWordPress依存実装が存在する。

| Current implementation | Current behavior | Target |
|---|---|---|
| `WordPressRehearsalReminderScheduler` | `wp_schedule_single_event()` / `wp_clear_scheduled_hook()` による稽古Reminderの単発予約・取消 | StageArt Job Queueへの登録・取消 |
| `ParticipantDataRetentionSchedule` | `wp_schedule_event()` による日次処理、`wp_schedule_single_event()` による15分後Follow-up、`wp_next_scheduled()` による重複確認 | StageArt Job QueueのRecurring / Delayed Job |
| `Presentation\\Plugin::boot()` | WordPress Action HookでReminder Handlerを登録し、Retention Scheduleを登録 | CLI WorkerのJob Handler Registry |
| `WordPressNotificationDispatcher` / `WordPressEmailNotificationAdapter` | WordPress Action Hook / `wp_mail()` を利用 | 独立したNotification / Mail Adapter（Schedulerとは別の移行対象） |

既存のApplication Port（`RehearsalReminderSchedulerInterface`）は、移行時に再利用可能性を評価する。具体的なWordPress Adapterを残したまま独立稼働できるとみなしてはならない。

`WordPressNotificationDispatcher`はAdapterの例外をログへ記録するが、配信Retry Queueは持たない。`SendRehearsalReminderUseCase`はReminder送信済み状態を保存してからDispatcherを呼び出すため、現状は重複送信を抑止する一方、配信失敗後に自動再試行されず通知が欠落する可能性がある。移行時は受信者ごとのDelivery Record、結果確定、Idempotency、Retryを設計する。

Public Site GenerationのGeneration Queue / Workerは設計書上の目標であり、`CurrentStateAudit.md` の調査時点では実装されていない。今回のJob Queue共通基盤を利用する将来対象として扱い、既存実装として数えない。

---

# 12. Migration Policy

移行は以下の順序で行う。既存機能を一度に置き換えない。

1. Job QueueのPersistence Schema、Application Port、CLI Worker、Job Handler Registryを設計・実装する。
2. Workerの排他制御、Lease回収、Idempotency、Retry、実行履歴を検証する。
3. Rehearsal ReminderをJob Queueへ移行し、WP-Cronとの二重実行を防いだうえで配信結果を検証する。
4. Participant Data RetentionをRecurring / Delayed Jobへ移行し、削除対象・件数・Follow-up動作を既存仕様と照合する。
5. Public Site GenerationをJob Queueへ接続する段階で、Generation Requestの集約・Atomic Publish・Retryを検証する。
6. 各移行の検証完了後、対応するWP-Cron Hook / Adapterを削除する。
7. System CronからCLI Workerが実行されることを、WordPress未導入環境で検証する。

移行中にWP-CronとSystem Cronの両方を有効にする場合、同じJobを二重処理しないための排他・Idempotencyを先に確立する。切替手順と既存予約データの移行方法は実装段階で別途定義する。

---

# 13. Non-Goals

本方針は、以下を直ちに実装・変更するものではない。

- 特定Queue製品やPHP Frameworkの選定
- Database製品・Hosting構成の変更
- 既存Business Rule、通知対象、Retention期間の変更
- Backup / Replication方式の変更
- 未実装のアンケート依頼メール等の実装
- 既存WP-Cron処理の即時削除

実装・DB Migration・Server Cron設定・Deploymentは、それぞれの作業範囲と検証計画を別途承認して進める。
