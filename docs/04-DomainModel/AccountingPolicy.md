# StageArt Blueprint

# Domain Model : Accounting Policy

Version : 1.5（2026-12-03 追記：D-1 会計決算確定との関係の注記を加えた。D-1 は設計確定・実装は未承認。本書の会計方針そのものは変更しない）

---

# Purpose

本書は、Production AccountingとOrganization Accountingの関係、および未収金・未払金・精算・決算後修正、Accounting開始時の初期純資産に関する確定方針を定義する。

Journal Entry自体の基本構造・貸借・POSTED / REVERSED等はJournal Entry Domainで定義する。

---

# Organization Accounting as Source of Truth

Productionの会計は、Organizationの会計から独立した別会計帳簿として管理しない。

Productionに関連するJournal Entryは、必ず所属OrganizationのAccountingに含まれる。

基本構造：

Organization
    ↓
Journal Entry
    ↓
Production（該当する場合）

同一のJournal Entryを、Organization / Project / Productionの各Scopeから集計して参照できる。

Production AccountingとOrganization Accountingを別々の仕訳として二重計上しない。

---

# Production Accounting

Production単位の収支は、Productionに紐付くJournal Entryを集計して算出する。

Production Accountingは、Production固有の別Journal帳簿ではない。

例えば、Production Aに関する以下の取引は、すべてOrganization Accountingにも同時に反映される。

- Ticket Revenue
- Venue Cost
- External Staff Cost
- Goods / Purchase Cost
- その他Production関連収支

---

# Journal Entry Timing

会計上の取引は、現金の入出金時だけでなく、取引が確定した時点でJournal Entryとして計上できる。

特にProductionでは、取引条件によって受取権利・支払義務が確定した時点で未収金・未払金を計上できる。ただし、標準のチケット当日精算運用では、予約成立だけでは売上・入金・未収金を計上せず、当日Check In時に実際に代金を受領した時点で入金とTicket Revenueを同時に計上する。その他の取引は、その取引条件に応じて未収金・未払金と実際の入出金を処理する。

---

# Accounts Receivable / 未収金

取引条件により受取権利が予約・取引確定時点で発生した場合は、未収金として計上できる。ただし、標準のチケット当日精算運用では予約成立だけで未収金を計上しない。

標準運用例：30,000円のチケット代金を当日Check In時に受領した場合、実際の受領を示すPayment Factに基づき、入金とTicket Revenueを同時に計上する。具体的なDebit / CreditおよびAccountはTicket / Payment / Journal Entry仕様に従う。

未収金が正当に計上されている取引では、実際の入金時に未収金を消し込む。

キャンセル、免除、金額修正等によって未収金を消す場合は、入金とは区別された調整として記録し、理由を追跡可能にする。

---

# Accounts Payable / 未払金

会場費、外部スタッフ費、物品購入費等について、予約・依頼時点で支払額が確定している場合、未払金として計上できる。

例：会場費30,000円の予約が確定した場合

会場費 30,000 / 未払金 30,000

実際の精算・支払時に未払金を消し込む。

実際の支払額が当初計上額と異なる場合は、当初の未払金を相手勘定として差額を調整する。

---

# Settlement Difference

未収金・未払金の精算時に、当初計上額と実際の金額が異なる場合、差額を精算時のJournal Entryとして調整する。

これにより、予約・依頼時点の確定額と最終的な実額との差異を会計履歴上追跡できる。

当初のJournal Entryを直接書き換えない。

---

# Counterparty

未収金・未払金等の債権・債務については、可能な限り取引相手を特定できる情報を保持する。

例えば：

- Ticket購入者・関係者等のPerson
- 会場運営者等のOrganization
- 外部スタッフ等のPerson / Organization
- その他の取引先

決算時には、未収金・未払金を残高だけでなく「誰／どの取引について未精算なのか」という単位で確認できることを基本とする。

---

# Production Settlement

Productionの精算では、Productionに関連する未収金・未払金を確認し、必要な入金・支払・キャンセル・免除・差額調整等を行う。

最終的に未処理の未収金・未払金が残っていないことを確認できる状態を、Productionの決算完了条件の基本とする。ここでいう未収金に、チケット管理上の未収金（関係者予約の「代済み」）は含めない（TicketConsistencyPolicy「関係者予約・代済み・無料招待券」、2026-10-29確定）。

> **D-1（2026-12-03 設計確定、実装は未承認）**：D-1 の会計決算確定（会計決算状態 OPEN → CONFIRMED）の条件は、全メンバーのチケットバック精算の完了（不足も払い過ぎもない）だけとする（`ProductionLifecycle.md`「会計決算状態（D-1）」、D-1 設計書 §4：https://github.com/nisehatakiti/StageArt/blob/review/d1-accounting-closing-docs-final/docs/handoffs/D1-AccountingClosingConfirmation-Design.md ）。上記の未収金・未払金の解消確認は、D-1 の確定条件にも確定処理にも含めない（PO確定 U-9）。システムによる判定として先回りして加えることもしない。

未収金を免除等によって消す場合も、単純な残高削除ではなく、調整として履歴を残す。

---

# Production Completion

Productionの「決算完了」は、Productionに属する会計上の必要な精算・調整が完了したことを意味する。

Productionの決算完了は、Organizationの会計期間Closeとは別概念である。

> **D-1（2026-12-03 設計確定、実装は未承認）**
>
> - Production の決算は、会計決算状態（OPEN / CONFIRMED）で表す。会計決算状態は Lifecycle（Production Status）とは独立しており、COMPLETED は「公演完了」を意味し、決算の確定を意味しない（`ProductionLifecycle.md`「会計決算状態（D-1）」）。
> - 会計決算確定は OPEN → CONFIRMED の一方向で、取消・再オープンはない。Lifecycle が COMPLETED または CANCELLED の Production で行える。ARCHIVED は新たな遷移先として使わない。
> - CONFIRMED の後は、予算・経費・手入力仕訳・メンバー精算と精算取消・Check-in取消・チケットバック／ノルマ設定の変更を拒否する。会計情報の閲覧はできる。OPEN の間は、Lifecycle が COMPLETED・CANCELLED でも本書の会計操作ができる（Lifecycle による既存の制限は除く）。
> - 確定できる者は `Settlement.Manage` を持つ公演管理者・公演代理人・会計担当と、所属団体の Owner・団体管理者とする。団体 Owner・団体管理者の判定は D-5 の権限判定機構に従う。D-1 は D-5 全体の完了後に着手する。
> - 会計決算確定も、Organization の会計期間 Close とは別概念である。

Productionが会計期間をまたいだ場合でも、Journal Dateに従って各会計期間のOrganization Accountingへ反映する。

公演終了後に未収金・未払金が解消される場合、その消込・調整は解消された時点の会計期間に反映する。

---

# Cross-Period Production

Productionが複数の会計年度にまたがる場合、Production全体を公演終了時点の年度へまとめて転記しない。

各Journal Entryを発生日・Journal Dateに基づいて該当するAccounting Periodへ計上する。会計期間・月次・年度の判定に用いる日付は、Journal Dateを日本時間（JST）に変換した暦日（仕訳日）とする（JournalEntry.md「Journal Date」Version 1.1）。Productionが会計期間末時点で決算未確定の場合、当該Productionに関連する売上残高を期末に「仮売上」へ振り替える。Check In時点では仮売上への振替を行わない。仮売上は正式な売上・損益に含めず、Production決算確定時に正式な売上へ振り替える。公演原価は同じ期末処理で公演仕掛金として管理し、Production決算確定時に売上原価へ振り替える。

例えば、Productionが2026年度から2027年度にまたがる場合、2026年度末に未収金・未払金が残っていても、その残高をOrganization Accounting上に保持する。

翌年度に入金・支払・精算が行われた場合、その消込・差額調整を2027年度のJournal Entryとして計上する。

これにより、Production AccountingとOrganization Accountingの会計事実を完全に一致させる。

---

本項の役割分担・集計方針は、[団体会計と公演原価の管理方針](../OrganizationAccountingAndProductionCostPolicy.md)と併せて適用する。

# Provisional Production Sales / 仮売上

会計期間末時点でProduction決算が未確定の場合、当該Productionの売上残高を期末に「仮売上」へ振り替え、正式な売上・損益に含めない。Check In時点では仮売上への振替を行わない。仮売上は対象Productionおよび元の売上Journal Entryと関連付け、Production決算確定時に正式な売上へ振り替える。

仮売上のAccount Type、相手勘定および具体的なDebit / Creditは、既存のAccount Master・Journal Entry仕様と整合させる。勘定分類や仕訳方式を本書だけで推定・固定しない。正式な売上への振替はJournal Entryとして記録し、仮売上と正式売上を同時に二重計上しない。

# Production Work in Progress / 公演仕掛金

会計期間末時点でProduction決算が未確定の場合、当該Productionに帰属する原価はPerformanceごとの実施済み・未実施に分けず、Production決算確定まで持ち越す。対象原価はOrganizationに属する資産Account「公演仕掛金」で管理する。Production専用の独立した仕訳帳は作成しない。

基本仕訳：

- 期末の仕掛計上：借方「公演仕掛金」／貸方「対象となる費用科目」
- Production決算確定時の振替：借方「売上原価」／貸方「公演仕掛金」

仕掛計上のJournal Dateは対象会計期間の末日とし、売上原価への振替のJournal DateはProduction決算確定日とする。各仕訳はOrganizationに属し、対象Productionおよび元取引との関連を保持する。

公演会計の費目別原価・取引明細は元取引から追跡できるようにする。費用科目を仕掛金へ振り替えたことにより元取引の費目別表示を失ってはならない。Actualの集計では、元取引、仕掛計上仕訳、売上原価振替仕訳を区別し、同一原価を二重に計上しない。

本項は、公演仕掛金を使用する場合の基本的な仕訳関係を定める。原価の繰延べ単位はProductionとし、実施済みPerformanceと未実施Performanceの間で原価配分しない。公演仕掛金の対象は特定のProductionに直接紐づく費用に限る。複数Productionに共通する費用および団体全体の一般管理費は団体会計の費用として処理し、個々のProductionへの按分・配賦は行わず、公演仕掛金にも含めない。会計期間の開始月・締め処理は関連する会計期間仕様に従う。未確定のルールを実装者が独自に補ってはならない。

---

# Production and Organization Consistency

以下を確定原則とする。

> Production AccountingはOrganization Accountingの一部であり、Productionに紐付くJournal EntryはOrganization Accountingへ必ず反映される。

Production単位で見た収支とOrganization単位で見た該当Productionの収支は、同じJournal Entryを集計する限り一致する。

Production終了時に費目ごとの合計額をOrganization Accountingへ新たに転記する方式は採用しない。

---

# Organization Accounting and Production Cost

団体会計と公演会計の役割分担、公演別実績、および会計期間をまたぐ未完成公演の仕掛品は `OrganizationAccountingAndProductionCostPolicy.md` に従う。

本書との関係は次のとおりとする。

- 団体会計の公演別実績（売上・原価・収支・決算状態）は、公演に紐付くJournal Entryを集計して表示する。公演決算の確定時に、費目ごとの合計額を団体会計へ新たに転記しない（上記「Production and Organization Consistency」）。
- 期末の仕掛品計上と、公演決算確定時の仕掛品振替は、公演別実績の集計とは別の会計処理である。両者を混同しない。
- 仕掛品計上・振替によって費用勘定の残高が変わっても、公演会計の費目別原価と元取引の履歴は失わない。
- 仕掛品計上・振替の仕訳科目、Journal Date、仕掛品に含める原価の範囲は、同方針書「7. 会計処理上の留意点」のとおり未確定であり、確定するまで実装しない。

各時点の意味：

| 時点 | 意味 |
|---|---|
| 仕掛品計上の基準時点 | Organizationの会計期間の期末。期末時点で未完成の公演に対応する対象原価を、仕掛品残高として把握する |
| 公演決算確定日 | `AccountingUIAndReportingPolicy.md`「Production Closing」に従いProduction決算を確定した時点。当該公演の仕掛品を振り替え、売上・原価を確定する |
| 公演別実績への反映 | 公演決算確定により、団体会計の公演別実績で当該公演が確定済みとして扱われる時点。金額は各Journal EntryのJournal Dateに基づく集計であり、反映のための新たな転記は行わない |

> **D-1（2026-12-03 設計確定、実装は未承認）**：上表の「公演決算確定日」の仕掛品振替、および仮売上から正式な売上への振替は、D-1 の会計決算確定の条件にも処理にも含めない（PO確定 U-9）。D-1 の確定は会計決算状態・確定日時・確定者を記録するだけで、仕訳を作らない。これらの振替は上記のとおり未確定であり、確定するまで実装しない。団体実績一覧の「確定済み」は、D-1 の後は会計決算状態が CONFIRMED であることで判定する。

---

# Post-Closing Adjustment

Productionが決算完了しCOMPLETEDとなった後に、計上漏れ・金額誤り等が発覚した場合でも、Productionの過去Journal Entryを直接書き換えない。

決算後修正は、新たなAdjustment Journal Entryとして記録する。

基本Flow：

Production決算完了
    ↓
COMPLETED
    ↓
計上漏れ・誤り発覚
    ↓
Adjustment Journal Entry
    ↓
Production Actualへ反映
    ↓
Organization Accountingへ反映

決算後修正は、Organization Accountingにも通常の会計取引として反映される。

決算完了時点の状態と、決算後修正後の現在状態を追跡できることを基本とする。

> **D-1（2026-12-03 設計確定、実装は未承認）**：D-1 の後、COMPLETED は公演完了を意味し、会計決算が OPEN の間は通常の会計操作で訂正できる（Lifecycle による既存の制限は除く）。本節の「決算後」は会計決算確定（CONFIRMED）後と読み替える。CONFIRMED の後は手入力仕訳の登録も拒否する。Adjustment Journal Entry による確定後の訂正手段は別途仕様化・PO承認の後に設け、それまでは確定後の訂正はできない。確定の取消・再オープンや、強制解除などの迂回手段は設けない。

---

# Budget / Actual

Budgetは計画値、Journal Entryは実際に発生した会計Factとする。

ActualはJournal Entryから集計して算出し、Production単位およびOrganization単位で参照できるようにする。

Productionの決算後修正が発生した場合、修正Journal Entryを含めたActualを再集計する。

---

# Financial Statements

Organization Accountingでは、Journal Entryを正本として財務諸表を集計する。

BS / 貸借対照表とPL / 損益計算書は、企業会計向けの詳細な帳票をそのまま再現するのではなく、StageArtで使用する勘定科目数を前提とした簡潔な帳票とする。

原則として、それぞれA4用紙1枚に収まる構成を目標とする。

## BS Layout

BSはA4縦1枚を基本とし、資産と負債・純資産を左右に分けて表示する。

```text
┌──────────────────────────────────────┐
│        劇団○○　貸借対照表              │
│        YYYY年MM月DD日現在               │
├──────────────────┬───────────────────┤
│ 資産              │ 負債・純資産        │
│                  │                   │
│ 現金・預金        │ 未払金             │
│ 未収金            │ その他負債         │
│ その他資産        │                   │
│                  │ 初期純資産         │
│                  │ 累積収支           │
│                  │                   │
│ 資産合計          │ 負債・純資産合計    │
└──────────────────┴───────────────────┘
```

具体的な勘定科目はAccount Masterの定義に従う。BS表示のために別の残高正本を二重管理しない。

## PL Layout

PLはA4縦1枚を基本とし、収益と費用を左右に分けて表示する。

```text
┌──────────────────────────────────────┐
│        劇団○○　損益計算書              │
│        YYYY年度                        │
├──────────────────┬───────────────────┤
│ 収益              │ 費用               │
│                  │                   │
│ チケット収入      │ 会場費             │
│ 会費              │ 外注費             │
│ 助成金・補助金     │ 人件費             │
│ その他収入        │ 宣伝・印刷費       │
│                  │ 衣装・小道具費     │
│                  │ 交通費             │
│                  │ 消耗品費           │
│                  │ その他費用         │
│                  │                   │
│ 収益合計          │ 費用合計           │
├──────────────────┴───────────────────┤
│ 当期収支                                │
└──────────────────────────────────────┘
```

具体的な勘定科目はAccount Masterの定義に従う。PLの収益・費用はJournal Entryから集計し、PL専用の実績データを二重管理しない。

## Output

BS / PLはManagement Client上で表示できるだけでなく、A4帳票として出力できる構造を前提とする。

具体的な出力形式はOutput / Reporting設計で定義する。

---

# Initial Net Assets

Accounting開始時点のOrganizationには、既存の会計履歴が存在しない場合でも、開始時点の純資産を設定できるものとする。

OrganizationがAccountingを開始する際、初期純資産を入力する。

初期純資産は、OrganizationのAccounting開始時点における既存資産・負債を基準として設定する開始時点の純資産である。

基本関係：

```text
初期純資産 = 開始時点の資産 - 開始時点の負債
```

初期純資産は、以後のJournal Entryによって発生する収益・費用等とは区別して、Accounting開始時点のOpening状態として扱う。

その後の会計上の増減はJournal Entryを正本として記録・集計する。

BSでは、初期純資産とその後の会計活動による累積的な純資産変動を反映した結果を、負債・純資産側に表示する。

PLは対象会計期間のJournal Entryから収益・費用を集計し、当期収支を算出する。

初期純資産をJournal EntryのActualやPLの収益・費用として二重計上しない。

Accounting Activation時に初期純資産を設定するUIでは、利用者にDebit / Creditの詳細な初期仕訳を直接入力させることを基本としない。StageArt内部では、BSが成立するために必要なOpening Balanceとして会計データへ反映できる構造を持つ。

---

# Accounting Adoption / Activation

AccountingはOrganization単位のオプション機能とする。

StageArtの基本機能を利用するために、Accountingを有効化することを必須条件としない。

Organizationは、Accountingを使用せずに以下の基本的なProduction管理機能を利用できる。

- Production
- Rehearsal
- Timetable
- Participant
- Reservation等のProduction関連機能

会計を利用しないOrganizationに対して、Account Master、Budget、Journal Entry等の会計初期設定を要求してはならない。

## Initial Choice

Organizationの利用開始時に、Accountingを使用するかどうかを選択できる。

Accountingを使用する場合：

1. Accountingを有効化する。
2. 会計開始時点の現在資金および初期純資産を確認・入力する。
3. Opening Balanceを登録する。
4. その後、Account / Budget / Journal Entry等の会計機能を利用できる。

Accountingを使用しない場合：

1. Accountingは未開始状態とする。
2. 会計用の初期設定を要求しない。
3. そのままProduction管理へ進める。

## Current Funds at Activation

Accountingを有効化する時点で、Organizationは現在の資金を入力する。

UI上では「現在の資金」を分かりやすく入力できることを優先し、会計内部のDebit / Credit構造を初期設定画面へ直接要求しない。

現在資金は、会計開始時点のOpening BalanceとしてAccountingへ反映する。

現時点で必要な最低限の対象は流動資産とし、具体的な内訳はAccount Masterの設定に従う。

会計開始時点より前の過去取引を遡って入力することを、Accounting有効化の必須条件とはしない。

## Activation After Organization Start

Accountingを使用せずにOrganizationを開始した場合でも、後からAccountingを有効化できる。

後から有効化する場合も、基本Flowは同じとする。

Accounting未開始
    ↓
Accountingを有効化
    ↓
現在の資金を入力
    ↓
初期純資産を入力
    ↓
Opening Balanceを登録
    ↓
Accounting利用開始

会計を有効化する前のProduction管理や予約管理等を、会計利用開始のためにやり直すことを要求しない。

過去の取引について必要な場合のみ、Accounting開始後に追加のJournal Entryとして記録できる。

## Irreversible Activation

OrganizationでAccountingを一度有効化した後、Accountingを単純にOFFへ戻すことはできない。

これは、会計開始後に生成されたJournal Entry、Budget、Actual、未収金・未払金、Opening Balance等の会計履歴を非表示・無効化して会計事実を失わせることを防ぐためである。

Accountingを有効化した後は、AccountingをOrganizationの継続的な機能として扱う。

「会計を使わない状態へ戻す」ために、既存の会計データを削除・無効化する設計は採用しない。

## Organization Scope

Accountingの使用状態はOrganizationごとに管理する。

同一Personが複数Organizationに所属する場合でも、Accountingの使用状態はOrganizationごとに独立する。

例：

Organization A
    Accounting = 未開始

Organization B
    Accounting = ACTIVE

Organization C
    Accounting = ACTIVE

Organization AのAccounting未開始状態が、Organization BまたはCのAccounting利用を妨げてはならない。

## Accounting Availability and UI

Accountingが未開始のOrganizationでは、Accountingの初期設定を要求したり、会計データが「0円」であるかのように表示してはならない。

Accountingが未開始であることと、Accountingの残高が0円であることは別の状態として扱う。

Accounting未開始のOrganizationでは、Accounting機能を利用しない利用者に不要な会計設定を強制しない。

Mobile / Web UIでAccountingを表示する場合も、OrganizationのAccounting状態を基準として扱い、PersonのRoleによってAccounting機能そのものを別機能として分岐させない。

---

# Business Rules

- Production AccountingはOrganization Accountingから独立した別帳簿として管理しない。
- Productionに紐付くJournal Entryは所属OrganizationのAccountingへ必ず反映する。
- Production終了時に会計データを費目別にまとめてOrganization Accountingへ転記する方式は採用しない。
- Journal Entryは取引確定時点で計上できる。
- 予約・依頼時点で金額が確定した会場費・外部スタッフ費・物品購入費等は未払金として計上できる。
- 会計期間末に、決算未確定Productionの売上残高を仮売上へ振り替える。Check In時点では振り替えない。
- Production決算確定時に仮売上を正式な売上へ振り替える（D-1 の会計決算確定の条件・処理には含めない。PO確定 U-9）。
- Productionが会計期間をまたいでも、仮売上と公演仕掛金をProduction決算確定まで持ち越す。
- 標準のチケット当日精算運用では、予約成立だけで売上・入金・未収金を計上しない。
- 当日Check In時に実際にチケット代金を受領した場合は、Payment Factに基づき入金とTicket Revenueを同時に計上する。
- 取引条件により未収金・未払金が正当に計上されている場合は、実際の入出金時に消し込む。
- 未収金・未払金の差額は新しいJournal Entryとして調整する。
- Productionの決算完了はOrganizationの会計期間Closeとは別概念とする。
- Productionが会計期間をまたぐ場合、Journal Dateに従って各会計期間へ反映する。
- 団体会計の公演別実績は、公演に紐付くJournal Entryの集計として表示し、公演決算確定時に新たな転記を行わない。
- 期末の仕掛品計上・公演決算確定時の仕掛品振替は `OrganizationAccountingAndProductionCostPolicy.md` に従い、仕訳科目・Journal Date・対象原価の範囲が確定するまで実装しない。
- COMPLETED後の修正は新たなAdjustment Journal Entryとして記録する（D-1 の後は、会計決算確定（CONFIRMED）後の修正と読み替える。確定後の訂正手段は別途仕様化する）。
- Productionの決算は Lifecycle と独立した会計決算状態（OPEN → CONFIRMED の一方向）で表し、COMPLETED・CANCELLED の Production で確定する。確定の条件は全メンバーのチケットバック精算の完了だけとし、CONFIRMED 後は会計の変更操作を拒否し、閲覧は許可する（D-1。設計確定・実装は未承認。D-5 全体の完了後に着手）。
- ActualはJournal Entryから集計し、別の正本データとして二重管理しない。
- Organization AccountingとProduction Accountingは同一Journal Entryを異なるScopeで集計する。
- AccountingはOrganization単位のOption機能である。
- Accounting開始時に現在資金と初期純資産を設定する。
- 初期純資産はAccounting開始時点のOpening状態として扱う。
- 初期純資産をPLの収益・費用やActualとして二重計上しない。
- BSはA4縦1枚を基本とし、資産と負債・純資産を左右に分けて表示する。
- PLはA4縦1枚を基本とし、収益と費用を左右に分けて表示する。
- BS / PLはJournal Entryを正本として集計する。
- BS / PLはManagement Clientで表示し、A4帳票として出力できる構造を前提とする。
- BS / PLの具体的な勘定科目分類はAccount Masterの定義に従う。
