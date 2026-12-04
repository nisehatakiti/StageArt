# StageArt Blueprint

# Production Lifecycle

Version : 1.3

- 1.3（2026-12-03）：D-1（会計決算確定。設計確定、実装は未承認）を反映。COMPLETED を「公演完了」とし、会計決算の確定を Lifecycle から独立した会計決算状態（OPEN / CONFIRMED）として定義した。アーカイブ操作の廃止（2段階）を記載した。現行実装（D-1 の実装前）の動作の記述は「現行」と明記して残した。詳細は D-1 設計書（https://github.com/nisehatakiti/StageArt/blob/review/d1-accounting-closing-docs-final/docs/handoffs/D1-AccountingClosingConfirmation-Design.md）を正とする。
- 注記：未マージのブランチ `docs/d1-accounting-close-design`（2026-11-25）にある本書の「Version 1.3」は旧設計であり、本版とは別物である（取り込まない）。

---

# Purpose

ProductionのLifecycleを、企画から公演完了までの一連の業務として定義する。

Productionは公演当日をもって終了するものではなく、精算および公演完了までをProductionのLifecycleに含める。会計決算の確定は、Lifecycle とは独立した会計決算状態で管理する（「会計決算状態（D-1）」）。

---

# Lifecycle and Status

Production LifecycleとProduction Statusの対応は以下を確定仕様とする。

| Lifecycle | Production Status | 意味 |
|---|---|---|
| 企画 | DRAFT | Productionの企画・検討段階 |
| 予算策定 | PLANNING | 予算・体制・計画を固める段階 |
| 制作 | ACTIVE | 制作活動を開始した段階 |
| 稽古・広報・販売 | ACTIVE | 制作活動を継続している段階 |
| 公演 | ACTIVE | 公演を実施している段階 |
| 精算 | ACTIVE | 公演後の支払・未払金精算・会計処理を行う段階 |
| 公演完了 | COMPLETED | Productionの業務を完了した状態。会計決算の確定はLifecycleとは独立した会計決算状態で管理し、COMPLETED後も会計決算が確定（CONFIRMED）するまでは会計処理を続けられる（D-1） |
| Archive | ARCHIVED | 完了したProductionを保管する状態。**D-1 で廃止する（2段階）**。第1段階でアーカイブ操作を廃止し、既存データの読み込みのため値だけを残す（「Archive Rule」） |

> **D-1（2026-12-03 設計確定、実装は未承認）**：本書の以下の節で「決算完了」と書かれている Lifecycle 操作は、公演完了（ACTIVE → COMPLETED）を指す。会計の決算確定は「会計決算状態（D-1）」の操作であり、公演完了とは別である。

> **実装との差（PR #7 R14-A、2026-11-14 時点）**：実装ではDRAFTを廃止しており、新しいProductionはPLANNINGから始まる（`ProductionStatus`）。本文のDRAFTの記述は未整理のまま残っている（仕様の整理はユーザー判断）。main で作られたDRAFTのProductionは、スキーマ1.48.0のアップグレードでPLANNINGへ移す（ユーザー判断 2026-11-14。該当行のstatusだけを変更し、削除はしない）。

基本的なProduction StatusのLifecycleは、以下とする。

DRAFT
    ↓
PLANNING
    ↓
ACTIVE
    ↓
COMPLETED

（D-1 により COMPLETED → ARCHIVED の遷移は廃止する。既存の ARCHIVED データは読み込みのために残す。「Archive Rule」）

---

# 会計決算状態（D-1）

> D-1（2026-12-03 設計確定、**実装は未承認**）。詳細は D-1 設計書（https://github.com/nisehatakiti/StageArt/blob/review/d1-accounting-closing-docs-final/docs/handoffs/D1-AccountingClosingConfirmation-Design.md）を正とする。

| 会計決算状態 | 意味 |
|---|---|
| OPEN | 決算未確定（初期値）。通常の会計操作ができる |
| CONFIRMED | 決算確定済み。通常の会計変更を禁止する。閲覧はできる |

- 会計決算状態は Production Status（Lifecycle）とは独立している。Lifecycle の遷移で会計決算状態は変わらず、決算確定で Lifecycle も変わらない。公演が COMPLETED になっても自動的に CONFIRMED にはならない。
- 決算確定は OPEN → CONFIRMED の一方向で、取消・再オープンは認めない。確定後の訂正手段（調整仕訳）は別途仕様化し、それまでは確定後の訂正はできない。
- 決算確定できるのは、Lifecycle が COMPLETED または CANCELLED のときに限る。PLANNING・ACTIVE・ARCHIVED では確定できない。
- 確定の条件：全メンバーのチケットバック精算が完了していること（不足も払い過ぎもない。公演完了の精算条件と同じ判定）。既存の精算操作で解消できない払い過ぎがある場合は確定できず、OPEN のまま残る。仮売上・公演仕掛金の振替などは確定の条件に含めない。
- 確定できる者：`Settlement.Manage` を持つ PrimaryManager・公演代理人・会計担当と、所属団体の Owner・団体管理者。団体 Owner・団体管理者の判定は D-5 の権限判定機構に従う。D-1 は D-5 全体の完了後に着手する。
- 公演完了（ACTIVE → COMPLETED）の条件（PrimaryManager のみ、全メンバーの精算完了）は変えない。公演完了後、決算確定までは精算・精算取消ができ、精算取消で Lifecycle は ACTIVE に戻らない（COMPLETED かつ未精算の状態を許容し、その間は決算確定できない）。
- 既存の Production は、スキーマ移行時にすべて OPEN とする。既存データから CONFIRMED を推定しない。CONFIRMED にすべき Production は PO が指定し、別手順で確定する。
- 確定後に拒否する操作は「公演活動の制限」の「会計決算確定（CONFIRMED）後の制限（D-1）」による。

---

# Lifecycle Transition and Management GO

Production Statusは、単純な設定値の直接書き換えによって任意に変更することを基本としない。

Lifecycleの進行は、管理者がProductionの状況を確認し、次の段階へ進めることを明示的に承認した時点で実行する。

この承認を、Production Lifecycle上の管理者による「GO」として扱う。

基本Flow：

Productionの準備・確認
    ↓
管理者がGOを判断
    ↓
Lifecycle Transition Action
    ↓
次のProduction Status

例えば、企画・体制・計画を確認した管理者がGOを出した時点でDRAFTからPLANNINGへ遷移させる。

同様に、制作開始のGOによってPLANNINGからACTIVEへ遷移させる。

UIではStatusそのものを自由編集するのではなく、現在のLifecycleに応じた業務ActionとしてGOを提示することを基本とする。

Server Sideは、現在Statusから許可された遷移であることを検証する。

Lifecycle Transitionの最終判断はFrontendではなくServer Sideで行う。

---

# ACTIVE Scope

ACTIVEは、以下のProduction活動をすべて含む。

1. 制作
2. 稽古・広報・販売
3. 公演
4. 精算

これらをProduction Statusとして個別に追加しない。

Production StatusはLifecycle上の大分類を表し、ACTIVE内部の活動段階は別Statusとして管理しない。

---

# Completion Rule

公演終了だけではProductionをCOMPLETEDへ遷移させない。

Productionは、決算完了のGOを管理者が行った時点でCOMPLETEDとなる。

決算完了のGO（公演の完了、ACTIVE → COMPLETED）を行えるのはPrimaryManagerのみとする（2026-11-24確定、PR #8 統合）。それまでの会計業務（予算・経費・予算実績の確定・決算・精算の最終確定）は、PrimaryManager・公演代理人・会計担当が行える（ProductionDelegatePolicy.md「担当区分と権限一覧」）。

通常の会計利用時は、以下の流れを基本とする。

公演終了
    ↓
精算
    ↓
未払金・支払・差額調整等の会計処理
    ↓
決算完了の確認
    ↓
管理者が決算完了GO
    ↓
COMPLETED

ただし、Accountingを利用していないProduction、または会計データをStageArt上で管理しないProductionについては、決算金額をゼロベースとして確定することでCOMPLETEDへ遷移できるものとする。

ゼロベースでの決算確定は「実際の収支が必ず0円だった」という意味ではなく、「StageArt上で追加の会計処理を行わず、Productionを完了状態として確定する」ための完了方法である。

したがって、Accounting未使用のProductionを、会計機能が未実装であることだけを理由にCOMPLETEDへ進められない状態にしてはならない。

ゼロベース決算を選択した場合でも、ProductionがCOMPLETEDとなった事実およびゼロベースで決算を確定したことを履歴として保持できる構造を基本とする。

具体的な決算完了条件、ゼロベース決算の記録方法、およびAccounting側のClose処理はAccounting Domainで定義する。

> **D-1（2026-12-03 設計確定、実装は未承認）**：本節の「決算完了のGO」は公演完了（ACTIVE → COMPLETED）を指し、その条件（PrimaryManager のみ、全メンバーの精算完了）は変えない。会計の決算確定は、公演完了の後（または CANCELLED の後）に、Lifecycle とは独立した会計決算状態の操作として行う（「会計決算状態（D-1）」）。COMPLETED は会計決算の確定を意味しない。

## 公演活動の制限（2026-11-10、PR #7 レビュー R4・R5）

> 以下の表は現行実装（D-1 の実装前）の動作である。D-1 の実装後の変更点は、本節末尾の「D-1 の実装後の変更点」と「会計決算確定（CONFIRMED）後の制限（D-1）」による。

Production Statusごとに、受け付ける操作を以下に確定する。「拒否」はHTTP 409 `stageart_production_closed` を返し、何も変更しない。

| 操作 | DRAFT / PLANNING / ACTIVE | CANCELLED（中止） | COMPLETED（決算完了） / ARCHIVED |
| --- | --- | --- | --- |
| 予約・当日券販売 | 可 | 拒否 | 拒否 |
| Check-in・NO_SHOW・attribution変更・受付での人数減 | 可 | 拒否 | 拒否 |
| セルフサービスの予約変更（人数・氏名等） | 可 | 拒否 | 拒否 |
| セルフサービスの予約取消 | 可 | **可**（中止公演の予約を整理するため） | 拒否 |
| Check-in取消（返金あり・なし） | 可 | **可**（来場済みの返金のため） | 拒否 |
| メンバー精算・精算取消 | 可 | 可（実施済み公演分の精算） | 拒否 |
| チケットバック・ノルマ設定の変更 | 可 | 可 | 拒否 |
| チケット価格・アーカイブ、販売設定、基本情報の変更 | 可 | 可 | 可（既存のルールどおり） |
| Performanceの編集 | 可 | 可 | 拒否（既存どおり422） |
| Performanceの中止 | 可 | 可 | 拒否（409。R6で変更） |

- CANCELLEDは「新たな公演活動はしないが、既存の予約の取消・返金と、実施済み公演分の精算は行う」状態とする。Performanceの編集・中止も既存どおり受け付ける。
- COMPLETED（決算完了）は精算が締まった状態であり、精算結果を変える操作（予約取消、Check-in取消、精算・精算取消、チケットバック設定の変更）と、公演の事実を変える操作（Performanceの編集・中止）はすべて拒否する。決算完了後の訂正は下記「決算完了後の訂正（設計課題）」による。
- Performanceの中止は、以前（Phase 2、R5）は決算完了後も「訂正」として許可していたが、R6（2026-11-10）で拒否に変更した。現在のチケットバック計算はPerformanceの状態を参照しないため、中止によって確定額が変わることはないが、決算完了後の記録は変更しないという原則に合わせる。
- 決算完了時にRESERVEDの予約はすべて取り消されるため、COMPLETEDの公演に取消可能な予約は残らない。

### D-1 の実装後の変更点（設計確定、実装は未承認）

- 上表の「COMPLETED（決算完了）」は「COMPLETED（公演完了）」と読み替える。COMPLETED は精算が締まった状態ではなくなる。
- メンバー精算・精算取消：COMPLETED でも、会計決算が OPEN の間はできる。拒否の条件は Lifecycle（COMPLETED）から会計決算状態（CONFIRMED）に変わる。ARCHIVED（既存データのみ）は引き続き拒否する。
- その他の行（予約・受付・予約取消・Check-in取消・チケットバック／ノルマ設定・Performance の編集と中止）の Lifecycle による制限は変えない。COMPLETED では、確定チケットバック額を変える操作は引き続き拒否されるため、公演完了後に新しい精算対象は生じない。

### 会計決算確定（CONFIRMED）後の制限（D-1）

会計決算状態が CONFIRMED の Production（Lifecycle は COMPLETED または CANCELLED）では、Lifecycle による上表の制限に加え、以下を 409 `stageart_production_accounting_confirmed` で拒否する。閲覧はすべてできる。

| 操作 | CONFIRMED 後 |
| --- | --- |
| 予算の新規作成・編集・確定 | 拒否 |
| 経費の登録・編集・申請・取り下げ・再申請・承認（自動仕訳を含む）・却下 | 拒否 |
| 手入力仕訳の登録 | 拒否 |
| メンバー精算・精算取消 | 拒否 |
| Check-in取消（返金あり・なし。CANCELLED を含む） | 拒否 |
| チケットバック設定・ノルマ設定の変更（CANCELLED を含む。どちらか一方の変更でも更新全体を拒否） | 拒否 |
| セルフサービスの予約取消 | CONFIRMED を理由とした制限は加えない（仕訳に影響しないため。Lifecycle による既存の制限は維持） |
| 会計情報の閲覧 | 可 |

- 会計決算が OPEN の CANCELLED では、上表の現行どおり Check-in取消・チケットバック／ノルマ設定の変更・精算ができる。
- COMPLETED かつ CONFIRMED の場合、チケットバック／ノルマ設定の変更と Check-in取消は、Lifecycle による既存の判定（409 `stageart_production_closed`）が先に当たる。判定順は変えない。CANCELLED かつ CONFIRMED の場合の Check-in取消は、会計決算確定による拒否（409 `stageart_production_accounting_confirmed`）となる（D-1 設計書 §11.1）。予約取消には D-1 による制限を加えない。精算・精算取消は、D-1 設計書 §9 に従い CONFIRMED による拒否を優先し、409 `stageart_production_accounting_confirmed` を返す。

## 決算完了の精算条件（2026-11-10、PR #7 レビュー R7）

決算完了は、すべてのメンバーについて「精算済み額 ＝ 確定チケットバック額」のときにだけ受け付ける。

| 状態 | 決算完了 | HTTP |
| --- | --- | --- |
| 精算済み額 ＜ 確定額（未精算あり） | 拒否（既存） | 422 `stageart_production_settlement_incomplete` |
| 精算済み額 ＞ 確定額（払い過ぎ） | 拒否（R7） | 422 `stageart_production_settlement_overpaid`。`data.total_overpaid_amount` と、メンバーごとの `person_id`・`confirmed_ticket_back_amount`・`settled_amount`・`overpaid_amount` を返す |
| すべてのメンバーで一致 | 可 | 200 |

- 払い過ぎは、精算の後にCheck-inを取り消した（返金した）場合に起きる。取消で確定額が減っても、精算記録は変わらないため。
- 判定の対象は、確定額のあるメンバーと精算記録のあるメンバーの和集合とする。担当したCheck-inがすべて取り消されたメンバーは確定額の一覧から消えるため、精算記録の側からも確認する。
- 判定は決算完了のトランザクション内で、Production行の排他ロックの下で行う。Check-in取消（共有ロック）、精算・精算取消（排他ロック）は、決算完了より先に確定していれば判定に反映され、後であれば決算完了の確定を待って拒否される（409）。
- 払い過ぎの解消は、決算完了の前に現在ある操作で行う：そのメンバーの精算を取り消し（最後の1回分）、確定額で精算し直す。精算明細・返金の会計処理・精算の仕訳化は、R7では追加していない（「決算完了後の訂正（設計課題）」）。
- **制約（未解決）**：精算取消は「最後の1回分」を1回だけ戻す操作である。精算を複数回に分けて行った後に払い過ぎになった場合（例：300円＋300円を精算した後、確定額が0円になった）、取消しても払い過ぎが残り、それ以上は取り消せない。この場合、現在の操作では決算完了できない。精算の調整（減額・返金の記録）を行う手段が必要であり、「決算完了後の訂正（設計課題）」と合わせて仕様判断が必要。
- CANCELLEDのProductionは決算完了できない（ACTIVEからのみ）ため、この判定の対象外。CANCELLEDの公演でも精算後の返金で払い過ぎは起こりうるが、現在はそれを締める操作がない。
- **D-1（設計確定、実装は未承認）**：会計決算確定（「会計決算状態（D-1）」）は、本節と同じ精算判定（不足も払い過ぎもないこと）を、COMPLETED と CANCELLED の Production に適用する。CANCELLED の Production も、この判定を満たせば会計決算を確定できる。上の「制約（未解決）」の払い過ぎがある Production は、会計決算も確定できず OPEN のまま残る（例外は設けず、解消手段も今回は作らない）。
- 精算サマリーAPI（`GET /productions/{id}/settlement`）は、メンバーごとに `overpaid_amount`（精算済み額 − 確定額、正のときのみ。それ以外は0）を返す。`outstanding_amount` は従来どおり0未満にしない。

## Production単位のロック規約

上の制限を、実行中の操作と同時に発生した決算完了・中止・設定変更に対しても保つため、各操作はトランザクションの最初にProduction行をロックし、以下の順序でロックを取得する。逆順の取得はしない。

| 順 | ロック | 取得する処理 |
| --- | --- | --- |
| 1 | Production行・共有ロック（`LOCK IN SHARE MODE`、取得時にStatusを確認） | 予約、当日券、Check-in、NO_SHOW、Check-in取消、人数変更、attribution変更、セルフサービスの変更・取消、Performanceの中止 |
| 1 | Production行・排他ロック（`FOR UPDATE`） | 決算完了、中止、ACTIVE化、アーカイブ、メンバー精算、精算取消、Production基本情報・定員・公演時間の変更、PrimaryManager変更、チケット販売設定、チケットバック・ノルマ設定、チケット価格の変更・アーカイブ、Performanceの編集（定員を含むため。R6）|
| 2 | Performance行（`FOR UPDATE`、ロック下で再読込） | 席数を確保する処理（予約・当日券・人数増）、Performanceの編集・中止 |
| 3 | Reservation行（`FOR UPDATE`、ロック下で再読込） | 既存Reservationを変更する処理 |
| 4 | 発券・CheckIn・仕訳・精算記録・設定の書き込み | 上記の後 |

- 予約・受付は互いに並行して実行できる（共有ロック同士）。排他ロックを取る処理は、実行中の予約・受付の確定を待ってから実行され、その間に始まった予約・受付は、排他ロック側の確定を待ってから確定後の状態を読む。
- 状態の判定（決算完了・中止の判定、チケットバック確定額、精算済み額、定員、チケット価格）は、すべてロックの下で同じトランザクション内で読んだ値で行う。ロック取得前に読んだ値は、権限確認と早期の入力チェックにだけ使う。
- Production行・Performance行・Ticketの保存は行全体を書き込むため、必ずロック下で読み直したものを変更して保存する。ロック前に読んだ古いコピーを保存しない（例：設定変更の保存で、直前に確定した決算完了をACTIVEに戻さない）。
- 予約・当日券は、ロック取得後にTicketを読み直し、その時点の価格をpriceSnapshotとして記録する。価格変更は排他ロックを取るため、予約は「変更前の価格で先に確定する」か「変更の確定を待って新しい価格で確定する」かのどちらかになる。確定済みReservationのpriceSnapshotは価格変更で変わらない。
- Performanceの定員変更（Performanceの編集、およびProduction定員変更による一括上書き）はProduction行の排他ロックの下で行うため、実行中の予約・当日券・人数増の確定を待ち、その間に新しい予約は確定しない。ロック下で予約済み席数（CANCELLED以外のReservationの人数の合計。予約時の定員判定と同じ）を読み直し、定員を引き下げて予約済み席数を下回る場合は拒否する（409 `stageart_capacity_below_reservations`、定員も予約も変更しない）。詳細は `23-CapacityPolicy.md`。
- 同一メンバーへの精算が同時に行われた場合、後の処理は先の処理の結果を読み、未精算額がなければ精算しない（NothingToSettle）。
- **D-1（設計確定、実装は未承認）**：会計決算確定は Production 行の排他ロックを取る（上表の「決算完了」と同じ順1）。予算・経費・手入力仕訳を更新する9つの UseCase は、トランザクションの最初に Production 行の共有ロックを取り、同じトランザクション内で会計決算状態を確認してから書き込む。手入力仕訳の登録は、`productionId` を持つ（公演に属する）仕訳だけを対象とし、公演に属さない団体の仕訳は対象外とする（D-1 設計書 §8.3.1）。経費の行をロックする UseCase は、Production 行の共有ロックの後に経費の行を排他ロックする（順1 → 下位の行）。アーカイブは D-1 で廃止する。

## ロック失敗とDB障害

| 状況 | 処理 | HTTP |
| --- | --- | --- |
| Statusが操作を許さない | ROLLBACK、何も変更しない | 409 `stageart_production_closed` |
| ロック待ちタイムアウト（MySQL 1205）・デッドロック（1213） | トランザクション全体をROLLBACKし、何も確定しない | 503 `stageart_database_busy`（`data.retryable: true`、`Retry-After: 2`） |
| その他のDB障害（テーブル欠落、COMMIT失敗、接続断など） | ROLLBACK（可能な場合） | 500 `stageart_internal_error`（詳細はサーバーログのみ） |

- 503は「何も保存されていないので、同じ操作をもう一度実行できる」ことを表す。クライアントは自動で再送せず、利用者に「保存されなかったので再度実行してほしい」と伝える。
- 500は結果が不明な場合を含むため、再試行可能とは表示しない。

## 決算完了後の訂正（設計課題、R6時点で未実装）

決算完了後に誤りが見つかった場合の訂正方法は、以下の方向で将来設計する。公演の再開機能は実装しない（R5・R6の決定）。

- 決算完了後は、精算記録・予約・Check-in・チケットバック設定を変更・削除しない（現在の実装で拒否している）。
- 訂正は、元の記録を残したまま、追加精算・返金・調整として新しい記録を追加する方向とする。既存の会計仕様（`AccountingConsistencyPolicy.md`「Reversal and Adjustment」、`JournalEntryConsistencyPolicy.md`「Reversal and Correction」：POSTED仕訳は変更・削除せず、Reversal / Adjustmentで記録し履歴を追跡する）と同じ考え方である。
- 訂正ごとに、訂正理由・実行者・日時・対象金額（対象メンバー・対象公演）を監査履歴として残す。
- 既存の精算履歴を保持する。

設計時に決める必要がある点（現行仕様との差。勝手に確定しない）：

1. 現在の精算記録（`ProductionMemberSettlement`）は、累計精算額と「最後の1回」（金額・実行者・日時）だけを保持し、精算・精算取消のたびに上書きする。1回ごとの精算履歴は残らない。上記の「訂正ごとの監査履歴」には、精算の明細（履歴テーブル）が新たに必要。
2. メンバー精算は現在Journal Entryを生成しない。訂正を「調整仕訳」として記録する場合、精算そのものを会計（未払金・支払）として仕訳するかどうかを先に決める必要がある。
3. 調整を記録できる権限（PrimaryManagerのみか）、決算完了の取消（COMPLETED→ACTIVE）を認めないこととの関係、ARCHIVED後の扱い。

この課題は `docs/handoffs/PR7-RoadmapAdditions.md` に記録している（全体ロードマップ `docs/StageArtDevelopmentRoadmap.md` は現在 `main` にだけあるため、取り込み後に本体へ反映する）。

**D-1（設計確定、実装は未承認）**：本節の課題は、会計決算確定（CONFIRMED）後の訂正として扱う。D-1 では、公演の再開も会計決算確定の取消・再オープンも設けない。確定後の訂正は調整仕訳の方針（元の仕訳を書き換えず、訂正履歴を残す）とするが、具体的な登録・承認・監査の方法は別途仕様化し、PO の承認後に実装する。それまでは確定後の訂正はできない。上の3の「ARCHIVED後の扱い」は、アーカイブ操作の廃止（「Archive Rule」）により対象外となる。

---

# Archive Rule

> **D-1（2026-12-03 設計確定、実装は未承認）：アーカイブは廃止する（2段階）。**
>
> - 第1段階（D-1 と同時）：COMPLETED → ARCHIVED の遷移とアーカイブ操作（API・画面）を廃止する。既存データの読み込みのため、`ProductionStatus` の ARCHIVED の値と、ARCHIVED を終了した公演として扱う既存の分岐は残す。新たに ARCHIVED を作ることはない。ARCHIVED は会計決算確定の対象にもしない。
> - 第2段階（既存データの確認後、別途承認）：ARCHIVED の値と関連する分岐・記述を削除する。既存データの削除・変更・移行は別途 PO の承認を要する。
>
> 以下は廃止前の仕様の記録である。

COMPLETEDとなったProductionは、必要な参照期間を経てARCHIVEDへ移行できる。（D-1 で廃止）

ARCHIVEDは、業務が完了したProductionの保管状態を表す。

ARCHIVED後の新規Business Activityは原則として禁止し、過去データの参照はAuthorizationに従って許可する。

---

# Cancelled

CANCELLEDは通常のLifecycle進行とは別の中止状態として保持する。

CANCELLEDは、DRAFT、PLANNING、ACTIVE等の通常Lifecycleからの中止を表すものであり、通常の完了経路であるCOMPLETEDとは区別する。

---

# Business Rules

- Production Lifecycleは企画から公演完了までを対象とする。会計決算の確定は Lifecycle とは独立した会計決算状態（OPEN / CONFIRMED）で管理する（D-1。実装は未承認）。
- 公演終了だけではProductionをCOMPLETEDにしない。
- DRAFTは企画段階を表す。
- PLANNINGは予算策定段階を表す。
- ACTIVEは制作、稽古・広報・販売、公演、精算を含む活動中の状態を表す。
- 制作、稽古・広報・販売、公演、精算をProduction Statusとして個別追加しない。
- COMPLETEDは公演の完了を意味する。会計決算の確定（CONFIRMED）を意味しない（D-1）。
- Accounting未使用またはStageArt上で会計処理を行わないProductionは、ゼロベースで決算を確定してCOMPLETEDへ遷移できる。
- ゼロベース決算は実際の収支が0円だったことを自動的に意味しない。
- ゼロベース決算を選択した事実は履歴として保持できる構造を基本とする。
- Production Statusの基本遷移はDRAFT → PLANNING → ACTIVE → COMPLETEDとする。COMPLETED → ARCHIVED の遷移は D-1 で廃止する（2段階。「Archive Rule」）。
- 会計決算の確定は COMPLETED または CANCELLED の Production に対して行い、取消・再オープンは認めない（D-1）。
- CANCELLEDは通常Lifecycleとは別の中止状態として扱う。
- Lifecycle Transitionは管理者による明示的なGOを起点として実行する。
- Statusの任意の直接書き換えを、通常のLifecycle操作として扱わない。
- Server Sideで現在Statusから許可されたLifecycle Transitionであることを検証する。
- 決算完了条件、ゼロベース決算の記録方法、およびClose処理の詳細はAccounting Domainで定義する。
- Production DomainはAccountingの詳細な仕訳処理そのものを管理しない。
