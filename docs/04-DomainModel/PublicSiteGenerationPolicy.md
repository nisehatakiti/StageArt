# StageArt Blueprint

# Public Site Generation Policy

Version : 1.1

---

# Purpose

StageArtから劇団の公開ホームページを生成・公開する方式を定義する。

非同期Jobの共通実行方式は、`docs/10-Architecture/SchedulerAndBackgroundJobPolicy.md` に従う。

StageArt Applicationと、一般観客が閲覧する公開サイトは同一アプリケーションとして直接結合させず、公開サイトを生成物として独立させる。

この分離により、StageArt Applicationの機能追加・改修・障害・仕様変更が、既に公開済みの劇団ホームページの表示や構造へ直接影響することを防ぐ。

---

# Canonical Architecture

基本構造は以下とする。

```text
StageArt Application
    │
    │ Organization / Production / Public Page Business Data
    ▼
Generation Request / Queue
    │
    │ Background Worker
    ▼
Generate / Validate
    │
    ▼
Atomic Publish
    │
    ▼
Organization Public Site
    ├─ Organization information
    ├─ Production information
    ├─ Past productions
    ├─ Public announcements
    └─ Ticket / Reservation entry points
```

StageArt Applicationは公開サイトのSource of Truthである。

公開サイトはStageArt Applicationのデータを直接参照して毎回画面を生成する方式を基本とせず、StageArt Applicationから生成された公開用成果物を独立して配置・公開する。

---

# Organization Public Site

Organization Public Siteは、劇団そのものを紹介する公開ホームページとして扱う。

Production Public Pageは、そのOrganization Public Site内またはOrganizationから導かれる公開導線として扱う。

既存のProduction Public Page Policyで定義されたProductionの公開状態・Public Visibility・公開情報を、生成時のSourceとして利用する。

---

# Generation Independence

公開サイト生成後は、StageArt Applicationの実装変更によって既存公開サイトのHTML/CSS/構造が自動的に変更されてはならない。

StageArt Application側で以下のような変更が行われても、既に公開済みのサイトは最後に生成・公開した状態を維持できる構造を基本とする。

- Domain Modelの変更
- REST APIの変更
- Management UIの変更
- StageArt ApplicationのFrontend変更
- Plugin内部実装の変更
- StageArtのバージョンアップ

公開サイトを更新する場合は、StageArt Applicationから明示的に再Generate / Publishする。

---

# Source of Truth

公開サイトの情報源はStageArt Applicationに一本化する。

公開サイト専用にProductionやOrganizationのBusiness Factを二重管理しない。

基本Flow：

```text
StageArt ApplicationでBusiness Dataを更新
        ↓
公開内容を確認
        ↓
Generation Requestを登録
        ↓
Background Workerが生成
        ↓
Generate / Validate
        ↓
Atomic Publish
        ↓
独立した公開サイトへ反映
```

生成済み公開サイトを直接編集してBusiness Dataを変更する運用は基本としない。

---

# Generation Trigger

公開サイト生成は、管理者の操作だけに依存せず、公開条件の変化を契機として自動的にGeneration Requestへ登録できる構造とする。

少なくとも以下を生成トリガーの対象とする。

1. Organization Public Siteを初めて公開するとき
2. ProductionのPublicity StatusがPRIVATEからPUBLICへ変更されたとき
3. 公開中Productionの公開対象Business Dataが変更されたとき
4. Flyer、Main Visual等の公開対象Assetが変更されたとき
5. Ticket / Performance / Venue等の公開対象情報が変更されたとき
6. 管理者が明示的に再Generateを要求したとき
7. 公開予約中または公開中のProductionの公開日時（Release At）が変更されたとき
8. 公開予約中または公開中のProductionが中止（Production LifecycleのCANCELLED）されたとき

7と8は必須の生成トリガーとする。公開済みProductionの通常の情報変更では、管理者の確認（YES / NO / あとで）によって再生成を見送れるが（`PublicSiteLifecycle.md`「Production Public Site Update」）、公開日時の変更と中止に伴う再生成は、この確認によって省略できない。Organization Public SiteがそのProductionを掲載している場合は、Organization Public Siteも同じく必須の更新対象とする。

公開対象情報が変更された場合、変更処理そのものの中で公開サイトを同期生成することを必須としない。変更に応じてGeneration Requestを登録し、後続のBackground Workerが処理できる構造を基本とする。

同一Organizationについて未処理のGeneration Requestが既に存在する場合は、不要な重複Jobを作成せず、既存Requestを再利用または集約できる構造とする。

---

# Generation Queue

Generation Requestは、公開サイトを生成するための非同期処理要求として扱う。

Requestには少なくとも対象Organization、要求時点、処理状態、および必要に応じて対象公開版を識別できる情報を持たせる構造を基本とする。

基本的な状態は以下を想定する。

```text
PENDING
   ↓
PROCESSING
   ↓
SUCCEEDED
```

失敗時：

```text
PROCESSING
   ↓
FAILED
```

FAILEDとなった場合でも、既存の正常な公開版を削除・上書きしてはならない。

リトライ可能な失敗については、Background Workerによる再試行または管理者による再Generateを許容する。

---

# Background Worker

Generation Requestの処理は、System Cronから定期的に起動されるStageArt CLI Background Workerを基本とする。

Background Workerは未処理のGeneration Requestを取得し、公開サイトの生成・検証・公開切替を行う。

基本的な実行順序は以下とする。

```text
System CronによるWorker起動
   ↓
PENDING Request取得
   ↓
PROCESSINGへ変更
   ↓
現在のStageArt Business Dataから生成
   ↓
生成物検証
   ↓
成功 → Atomic Publish
失敗 → FAILED
```

System Cronの実行間隔はInfrastructure設計で定義する。System CronはStageArt CLI Workerを起動するだけとする。

StageArtは独立したApplicationとして稼働し、WP-Cronを利用しない。Generation QueueおよびApplication Logicは、System Cronの実行環境やWordPressの起動方式に依存しない。

同一Requestを複数Workerが同時処理して二重公開することを防止するため、処理開始時の排他制御を行う。

---

# Atomic Publish

生成処理と公開中サイトの切替を分離する。

新しい公開版は、生成および最低限の検証が完了するまで現在の公開版を変更してはならない。

```text
Current Published Version
        │
        │ 維持
        │
        ├──────────────┐
        │              │
        ▼              ▼
   Generate New    Validate New
                       │
                    Success
                       │
                       ▼
                Atomic Publish
                       │
                       ▼
              New Published Version
```

新しい公開版の生成・検証に失敗した場合、現在公開中の版をそのまま維持する。

公開切替は、利用者から見て途中生成物が公開されない単位で行うことを基本とする。

---

# Publish Boundary

公開サイトの生成と一般公開は、Production / OrganizationのPublicity Policyに従う。

Publicity StatusがPRIVATEのProductionを一般公開用成果物へ含めてはならない。

Public VisibilityがOFFのProductionを公開サイト上に表示してはならない。

Publicity StatusがPUBLICとなり、公開条件を満たしたProductionは、Generation Requestを通じて公開サイトへ反映できる。

---

# Scheduled Release

予約公開（Publicity Status = PUBLIC、公開日時が未来）のProductionは、以下の方式で扱う。生成した公開サイトのPHPが公開可否を判定する方式は `PublicPageGenerationPolicy.md`「PHP Static Generation Model」に従う。

## 事前生成と情報公開の区別

- 「公開サイトの成果物を事前に生成すること」と「一般利用者へ情報を公開すること」は別の概念とする。
- 予約公開中のProductionは、公開日時より前に成果物を生成できる。成果物には公開対象情報と公開日時を埋め込む。
- 事前生成した成果物であっても、公開日時より前に一般利用者へ公開対象情報を表示してはならない。HTMLの出力だけでなく、画像等の公開対象Assetについても、公開日時より前に一般利用者が取得できない状態とする。その実現方式は、配置先の決定（「Custom Domain / Hosting」）とあわせて定義する。
- Publicity StatusがPRIVATEのProductionは、公開予約がないため事前生成の対象としない（「Publish Boundary」）。

## 公開可否の判定主体

- 公開可否は、公開サイト側の生成済みPHPが、Requestごとにサーバーの現在日時と埋め込まれた公開日時を比較して判定する。
- 判定のためにStageArt ApplicationへRequestごとに問い合わせない。StageArt Applicationが停止していても、生成済みの公開サイトは公開日時に従って表示を切り替える。
- 公開日時が到来すると、管理者の追加操作なしに対象情報が表示される。
- 公開日時の到来を検知するJobや、公開日時到来時の再生成は行わない（`docs/10-Architecture/SchedulerAndBackgroundJobPolicy.md` §8.3、§9）。

## 時刻の基準

- 公開日時はUTCのInstantとして保持し、成果物へもUTCとして埋め込む。公開可否の判定はUTC同士の比較で行う。
- OrganizationのTimezone（Release Timezone）は、管理画面での公開日時の入力と、公開サイト上での日時の表示に使用する。
- 公開可否の判定は、サーバーのローカルTimezoneやPHPの既定Timezoneに依存しない。サーバーのTimezoneをOrganizationごとに切り替えて判定する方式は採用しない（`PublicPageGenerationPolicy.md`「PHP Static Generation Model」と同じ）。

## 公開日時の変更

- 公開日時を変更した場合は、対象のProduction Public Site（および、掲載している場合はOrganization Public Site）を必ず再生成する（「Generation Trigger」7）。
- 再生成した成果物には、変更後の公開日時を埋め込む。再生成した版が公開された後は、変更前の公開日時では公開されない。
- 公開日時の変更そのものは、Business Dataとしてその時点で確定する。公開サイトへの反映状況は、変更の確定とは区別して管理する（「公開サイトへの反映状況の管理」）。
- 再生成の失敗・遅延は、管理者が把握できるようにする。古い生成結果が新しい生成結果を上書きしない仕組みを検討する。
- 再生成した版が公開されるまでは、変更前の公開日時を埋め込んだ版が動作する（「現行方式の設計上の制約」）。

## 公演中止

- 公開予約中または公開中のProductionを中止（Production LifecycleのCANCELLED。`ProductionLifecycle.md`「Cancelled」）した場合は、中止情報を反映した公開サイトを必ず再生成する（「Generation Trigger」8）。
- 中止は業務上必要な操作であるため、既存のLifecycleに従いCANCELLEDとしてその時点で確定し、公開サイトの生成完了を待たない。
- 中止後のページには中止情報を表示し、中止前の公開予定・公演情報が有効な情報として残らないようにする。
- 中止によって新しいPublicity Statusを追加しない。中止時のDomain上の状態遷移は、既存のProduction Lifecycleに従う。
- 再生成が失敗・遅延した場合に、管理者への通知と再試行を行う設計を検討する。
- 中止情報を反映した版が公開されるまでは、中止前の版が表示され続けるリスクが残る（「現行方式の設計上の制約」）。

## Organization Public Siteの最新公演

- 予約公開中のProductionをOrganization Public Siteの「最新公演」等に掲載する場合も、同じ公開日時を埋め込み、Organization Public Site側のPHPが判定する。
- 公開日時より前は、そのProductionを最新公演として表示せず、それまでの表示を維持する。Production Public Siteだけでなく、Organization Public Siteから公開前の情報が見えてはならない。

## 公開サイトへの反映状況の管理

生成の失敗・遅延に対しては、以下を設計要件とする。具体的な実装方式（データ構造、識別子の形式、通知の手段、再試行の回数・間隔等）は未確定とし、実装時に別途決定する。

- Business Dataの変更の確定と、公開サイトへの反映状況を区別して管理する。
- 生成対象の世代・バージョンを識別できるようにする。
- 古いBusiness Dataから生成した結果が、新しいBusiness Dataから生成した結果を上書きして公開されないようにする。
- 生成の失敗・遅延（未反映の状態）を、Organizationの管理者が把握できるようにする。
- 生成に失敗した場合の再試行と、運用者への通知を行う。

これらの要件は、生成の失敗・遅延を検知し、早く解消するためのものであり、次節の制約を解消するものではない。

## 現行方式の設計上の制約

公開日時の変更・中止に伴う再生成が失敗した場合、または変更前の公開日時までに公開切替が完了しなかった場合、「Atomic Publish」「Versioned Publication」により変更前の版が公開中のまま残る。変更前の版には変更前の公開日時が埋め込まれているため、変更前の公開日時に情報が表示される可能性がある。

既存の方針から導ける事実は以下のとおり。

- 公開日時の変更・中止はBusiness Dataとして先に確定し、Generation Requestは同じTransactionで登録され、生成は後続のBackground Workerが非同期に行う（「Generation Trigger」、`SchedulerAndBackgroundJobPolicy.md` §6）。Business Dataと公開中の版が一致しない期間が必ず生じる。
- 再生成が失敗した場合、Retry後にFAILEDとなり、変更前の版が公開中のまま残る（「Generation Queue」「Atomic Publish」）。FAILEDは運用者の確認対象であり、管理者による再Generateは許容されているが、Organizationの管理者が失敗を把握する仕組みは、既存の方針では定義されていなかった（本Policyでは「公開サイトへの反映状況の管理」で設計要件とした）。
- 生成の遅延（System Cronの起動間隔、Queueの滞留、RetryのBackoff、Worker・System Cronの停止）が変更前の公開日時をまたぐと、変更前の公開日時に変更前の版が表示される。公開日時を早める変更では表示が遅れるだけだが、公開日時を遅らせる変更と公開前の中止では、公開してはならない時刻に情報が表示される。
- 公演中止後に再生成が失敗した場合、中止情報を含まない変更前の版が公開され続ける。
- 排他制御は同一Requestの多重処理を防ぐものであり（「Background Worker」）、同一の公開サイトに対する複数Requestの公開順序を保証する記述はない。連続した変更で複数Requestが並行処理されると、古いBusiness Dataから生成した版が新しい版の後にAtomic Publishされ、上書きする可能性がある。

以下の条件を維持する限り、公開日時の変更・公演中止の後に再生成が失敗・遅延した場合、変更前の版のPHPが誤った公開条件で動作する可能性を完全には排除できない。これは現行方式の設計上の制約とする。

- 公開情報と公開日時をPHPに埋め込む。
- 公開可否の判定のためにStageArt Applicationへ問い合わせない。
- 公開可否を制御する別のファイルを設けない。
- 生成に失敗した場合は変更前の版を維持する。

変更前の版の削除・公開停止、別の公開制御ファイル、その他の新しい公開制御方式は採用しない。将来、この誤公開を完全に防止する必要が生じた場合は、別途承認を得たうえで公開制御方式を検討する。

## 公開予約の取消

公開予約の取消は、公演中止（Production LifecycleのCANCELLED）とは別の操作とする。以下の3点を区別する。

| 項目 | 扱い |
|---|---|
| 取消操作の可否 | 公開前であれば管理権限に応じて取り消せる（既存の方針。`03-BusinessFlowConsistencyPolicy.md` §3、`ProductionCreationWizardConsistencyPolicy.md`「Public Release Scheduling」） |
| 取消後のPublicity Statusの状態遷移 | 未決事項。既存の仕様に定義がない（`ProductionPublicPagePolicy.md` のPublicity Transitionは、PUBLICからPRIVATEへの遷移を定義していない） |
| 公開サイトへの反映方法 | 未決事項。取消は「Generation Trigger」の必須トリガーに含めない |

公開予約を取り消しても、公開日時を埋め込んだ版が公開サイトに残っている場合は、取消前の公開日時に情報が表示される可能性がある。取消の扱いを決定するまで、本Policyは取消に伴う状態遷移や生成トリガーを追加しない。

---

# Ticket / Reservation Boundary

StageArtはチケット販売・予約基盤そのものを担う。

外部チケット販売サービスをV1の基本構成として利用しない。

公開サイトは、StageArtで管理されるTicket / Reservationの販売・予約導線を提供する。

ただし、公開サイトのコンテンツ表示部分と、StageArt Applicationの販売・予約業務機能は分離する。

```text
Public Site
   │
   └─ Ticket / Reservation entry point
             ↓
       StageArt Application
             ↓
       Reservation / Ticket processing
```

公開サイトの生成物が独立していても、チケット販売処理自体を公開サイト内へ複製して二重管理してはならない。

---

# Failure Isolation

公開サイトはStageArt Applicationの通常画面を直接レンダリングする構造に依存しない。

これにより、StageArt Application側の一時的な障害や更新によって、既に公開済みの劇団ホームページ全体が同時に利用不能になるリスクを低減する。

ただし、Ticket / Reservation等のリアルタイム業務機能はStageArt Applicationとの接続を必要とするため、公開サイトのコンテンツ表示と業務処理の可用性を同一視しない。

---

# Versioned Publication

Generate / Publishされた公開サイトは、生成時点のBusiness Dataと公開テンプレートの組み合わせによる独立した公開版として扱える構造を基本とする。

再Generate / Publishを行うまでは、以前の公開版を維持できることを基本とする。

Generateに失敗した場合、既存の正常な公開版を破壊してはならない。

新しい公開版の生成・検証が完了した後に公開切替を行う。

Generation Requestの再試行によって新しい公開版が正常に生成された場合、正常な版のみを公開対象とする。

---

# Custom Domain / Hosting

公開サイトの配置先、独自ドメイン、DNS、CDN等の具体的なInfrastructureは別途決定する。

ただし配置先は、生成したPHPを実行でき、StageArt Applicationが停止していても公開日時の判定（「Scheduled Release」）を行えるものとする。

定期実行はSystem Cron等からStageArt CLI Workerを起動する。WP-CronはStageArtの実行基盤の選択肢に含めない。

本Policyでは、公開サイトがStageArt Applicationから独立した生成物として扱われ、非同期のGeneration RequestをBackground Workerが処理できることを定義する。

---

# V1 Scope

V1では、以下を優先する。

1. Organization Public Siteの生成
2. Production Public Pageの生成
3. 公演情報・劇団情報の公開
4. Ticket / ReservationへのStageArt内導線
5. StageArt Application変更から公開サイトを分離するGenerate / Publish構造
6. 公開設定・公開対象情報の変更に応じたGeneration Requestの自動登録
7. Background Workerによる非同期生成
8. 生成失敗時に既存公開版を維持するAtomic Publish

高度なCMS機能、公開サイトの自由なテーマ編集、外部販売サービス連携等はV1の必須条件としない。

---

# Business Rules

- StageArt ApplicationをOrganization / Productionの公開情報におけるSource of Truthとする。
- 劇団ホームページはStageArt Applicationから生成・公開する。
- 公開サイトはStageArt ApplicationのManagement UIをそのまま一般公開する方式としない。
- 生成済み公開サイトはStageArt Applicationの実装変更から独立して維持できるものとする。
- 公開サイトを更新する場合は明示的なGenerate / Publish、または公開対象情報変更によるGeneration Requestを起点とする。
- 管理者による公開設定・公開対象情報の変更に応じてGeneration Requestを自動登録できる。
- 公開日時の到来だけを理由にGeneration Requestを登録したり、ページを再生成したりしない。
- 公開可否は、公開サイト側の生成済みPHPがRequestごとに現在日時（UTC）と埋め込まれた公開日時（UTC）を比較して判定し、StageArt Applicationへ問い合わせない。
- 予約公開中のProductionは事前生成できるが、公開日時より前に一般利用者へ情報を表示しない。Organization Public Siteの掲載も同じ公開日時に従う。
- 公開日時の変更と公演中止は必須の生成トリガーとし、管理者の確認（YES / NO）によって再生成を省略できない。
- 同一Organizationの未処理Generation Requestは必要に応じて集約し、不要な重複生成を避ける。
- Generation Requestは非同期処理としてBackground Workerが実行する。System CronはWorkerの起動だけを担当する。
- 同一Requestを複数Workerが同時処理しないよう排他制御する。
- 新しい公開版の生成・検証が完了するまで現在の公開版を変更しない。
- 新しい公開版の生成に失敗した場合、既存の正常な公開版を破壊しない。
- PRIVATEまたはPublic Visibility OFFのProductionを公開サイトへ表示しない。
- StageArt自身がTicket / Reservation基盤を担い、外部チケットサービス連携をV1の前提としない。
- 公開サイトのコンテンツ表示とTicket / Reservation処理を分離する。
- StageArt Application障害時にも、既に生成済みの公開コンテンツは可能な限り独立して閲覧できる構造とする。
- System CronからCLI Workerを起動する。Application側はSystem Cron / WP-Cronの具体的な実行方式に依存しない。

---

# Design Principle

> StageArt Applicationで作り、公開サイトは独立して公開する。

> 公開サイトの生成要求はキューに積み、System Cronが起動するBackground Workerで処理し、成功した版だけを公開する。
>
> 情報公開日時の到来による表示切替にはCRONを使用しない。

StageArtのStageArt Applicationは劇団運営の正本であり、公開サイトはStageArt Applicationの現在の実装そのものではなく、StageArt Applicationから生成された公開成果物として扱う。

公開サイトの生成処理はStageArt Applicationの通常リクエストと分離し、Generation Queue / Background Workerを介して非同期に実行する。

新しい公開版が正常に生成・検証できるまでは現在の公開版を維持することで、StageArtの進化と劇団の公開サイトの安定性を両立する。
