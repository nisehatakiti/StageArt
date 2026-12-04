# StageArt Blueprint

# Domain Consistency Policy : Accounting

Version : 1.2（2026-12-03 追記：「Settlement and Closing」に「会計決算確定（D-1）との整合」を加えた。D-1 は設計確定・実装は未承認）

---

# Purpose

Accounting Domainについて、Organization / Project / ProductionのScope、Journal Entry、Reservation、Check In、仮売上の関係をCanonical仕様として定義する。

---

# Accounting Source of Truth

会計Factの正本はJournal Entryとする。

Production Actual、Project Actual、Ticket Revenue等をJournal Entryとは別の会計Factとして二重管理しない。

基本構造：

Business Event
    ↓
Accounting Processing
    ↓
Journal Entry
    ↓
Organization Accounting
    ↓
Project / Production Scope集計

---

# Accounting Scope

会計は以下のScopeから参照できる。

Organization
    = 団体全体の財務状況

Project
    = 企画全体の予実管理

Production
    = 個別公演の決算・収支確認

同一のJournal Entryを各Scopeから集計する。

Organization / Project / Productionごとに同じ取引を別仕訳として計上してはならない。

---

# Journal Entry Ownership

Journal Entryは必ず一つのOrganizationに所属する。

Productionに関連するJournal Entryは、そのProductionが所属するProjectおよびOrganizationのScopeから集計可能であることを基本とする。

Productionに関連する会計FactをProduction専用帳簿へ二重計上しない。

---

# Project Scope

Project Actualは、Projectに所属するProduction等に関連するJournal EntryをProject Scopeで集計する。

Project BudgetとProject Actualを比較することでProject全体の予実を確認する。

Project ActualをJournal Entryとは別の正本データとして保持しない。

---

# Production Scope

Production Actualは、Productionに関連するJournal Entryから集計する。

Production BudgetとProduction Actualを比較して、個別公演の収支および決算を確認する。

Production Settlementは表示・業務概念であり、独立した会計帳簿ではない。

---

# Provisional Ticket Sales / 仮売上

**仮売上への振替は会計期間末に行い、Check In時点では行わない。** 会計期間末時点でProduction決算が未確定の場合、当該Productionに関連する売上残高を仮売上へ振り替える。Production決算確定時に仮売上を正式な売上へ振り替える。

Reservation、Check In、入金等の業務Factと、売上・未収金等の会計仕訳は区別する。

基本Flow：

元の売上Journal Entry
    ↓
会計期間末（Production決算未確定）
    ↓
仮売上へ振替
    ↓
Production決算確定
    ↓
正式な売上へ振替

---

# Reservation and Accounts Receivable

Reservation成立によって将来受領する権利が発生する場合、その金額を未収金として管理できる。

標準の当日精算運用では、Reservation成立時点で売上・入金・未収金を計上しない。Check In時に実際に代金を受領した場合、Payment Factに基づいて入金とTicket Revenueを同時に計上する。契約等により予約時点で受取権利が別途確定するケースは例外として扱い、別途定義されたルールに従う。

標準の当日精算フロー：

Reservation成立
    ↓
予約Fact / Price Snapshotのみ
    ↓
当日受付で実際に代金を受領
    ↓
Payment Fact
    ↓
入金・Ticket Revenueを同時に計上

例外として、契約等により予約時点で受取権利が別途確定する場合に限り、明示された会計ルールに従ってAccounts Receivable / 未収金を計上できる。

Check In時点では仮売上への振替を行わない。CheckInCompletedだけでは仕訳を生成せず、Payment Factを計上根拠とする。仮売上への振替は会計期間末に行う。

---

# Provisional Ticket Sales Journal Entry

会計期間末を仮売上振替の契機とする。CheckInCompletedを仮売上仕訳のBusiness Eventにしない。正式な売上への振替はProduction決算確定時に行う。

Check In時点で仮売上振替仕訳は生成しない。会計期間末に元の売上Journal Entryを仮売上へ振り替える仕訳を生成する。具体的な貸借・相手勘定・Account Typeは関連Account / Journal Entry仕様と整合させる。

実際の入金が同時に発生する場合は、決済方法に応じて現金・預金等への消込を同時に行うことができる。

---

# No Show

No-ShowはCheck Inが完了していないため、Check Inの有無だけを理由に仮売上を記録しない。仮売上への振替対象は会計期間末時点の売上残高と既存の業務・会計ルールに基づいて判断する。

Version 1.1（2026-10-28確定）：No-Showの対象Reservationは代金受領済みを前提とし、入金・Ticket Revenueは実際の受領の記録に基づきTicketRevenueConsistencyPolicy「No-Show」に従って計上し、No-Showの確定だけを根拠に計上しない。Check InとNo-Showのどちらの経路でも同一Reservationにつき1回だけ計上する。No-Showになったことだけを理由に計上済みの売上を取り消さない。

No-Showを理由に過去のJournal Entryを直接削除・変更してはならない。

---

# Price Snapshot

Ticket Revenueの金額はReservation成立時点で保存されたPrice Snapshotを基準とする。

Ticket Masterの現在価格を参照して過去Reservationの金額を再計算してはならない。

GuestCountが複数の場合も、予約時点で確定した取引金額を基礎とする。

---

# Payment Timing

Revenue Recognitionと現金・預金の入出金は概念上区別するが、標準の当日精算運用では、Check In時に実際に代金を受領した時点で入金とTicket Revenueを同時に計上する。CheckInCompleted単独ではなく、Payment Factを仕訳生成の根拠とする。事前入金等、入金と売上のタイミングが異なる運用は本標準フローに含めず、採用する場合は別途仕様を定義する。決済手段によるAccountの選択はAccounting Account / Payment Domainに従う。

---

# Reversal and Adjustment

POSTED Journal Entryは直接変更・削除しない。

仮売上振替後のキャンセル、返金、金額修正等はReversalまたはAdjustment Journal Entryとして記録する。

元のJournal Entryとの関連を追跡可能にする。

---

# Idempotency

同一CheckInCompletedの再処理で受付Factを重複生成してはならない。入金・売上仕訳はPayment Factを根拠とし、同一Payment Factの再処理で会計Factを二重生成してはならない。仮売上振替は会計期間末の対象売上Journal Entryを基に一意に行う。

Accounting ProcessingはSource Event ID等を利用してIdempotentに処理する。

---

# Budget / Actual

Budgetは計画値、Journal Entryは実績の会計Factとする。

ActualはJournal Entryから集計する。

VarianceはBudgetとActualの差から算出し、独立した会計Factとして二重保存しない。

---

# Accounting Activation

AccountingはOrganization単位のオプション機能とする。

Accounting未開始のOrganizationに対して、Account Master、Budget、Journal Entry等の会計初期設定を必須にしてはならない。

Accountingを有効化する場合は、現在の資金を入力してOpening Balanceを登録する。

最低限、現金と預金を分けて入力できるものとする。

一度Accountingを有効化したOrganizationは、会計履歴保護のため単純にOFFへ戻せない。

---

# Accounting Period

Journal EntryにはJournal Dateを持たせ、該当するAccounting Periodへ計上する。

Productionが複数会計年度にまたがる場合でも、Production全体を一つの年度へまとめて計上しない。

各Journal EntryをJournal Dateに従って該当Periodへ計上する。

締められたAccounting PeriodのPOSTED Journal Entryを直接変更してはならない。

---

# Settlement and Closing

Productionの決算完了は、Productionに必要な未収金・未払金・返金・調整等の処理が完了した状態を意味する。

ここでいう未収金は会計上計上された未収金である。チケット管理上の未収金（関係者予約の「代済み」）は会計上の未収金と連動させないため、決算確定条件に含めない（TicketConsistencyPolicy「関係者予約・代済み・無料招待券」、2026-10-29確定）。

Productionの決算完了とOrganizationのAccounting Period Closeは別概念である。

ProductionがCOMPLETEDになった後に計上漏れ等が判明した場合も、過去仕訳を書き換えずAdjustment Journal Entryを追加する。

## 会計決算確定（D-1）との整合

> D-1（2026-12-03 設計確定、**実装は未承認**）。詳細は `ProductionLifecycle.md`「会計決算状態（D-1）」「Production単位のロック規約」と D-1 設計書（https://github.com/nisehatakiti/StageArt/blob/review/d1-accounting-closing-docs-final/docs/handoffs/D1-AccountingClosingConfirmation-Design.md ）§4・§8.3 を正とする。

- **状態**：Production の決算は会計決算状態（OPEN / CONFIRMED）で表す。Lifecycle とは独立し、COMPLETED は公演完了を意味して決算の確定を意味しない。確定は OPEN → CONFIRMED の一方向で、取消・再オープンはない。COMPLETED または CANCELLED の Production で確定できる。ARCHIVED は新たな遷移先として使わない。
- **確定の条件**：全メンバーのチケットバック精算の完了（不足も払い過ぎもない）だけとする。上記の未収金・未払金・返金・調整等の処理の完了、および仮売上・公演仕掛金の振替は、D-1 の確定条件にも確定処理にも含めない（PO確定 U-9）。確定処理は仕訳を作らない。
- **確定後の整合**：CONFIRMED の後は、仕訳を作る、または確定チケットバック額・精算に影響する操作（経費の承認、手入力仕訳の登録、Check-in取消、メンバー精算・精算取消、チケットバック／ノルマ設定の変更）と、予算・経費の変更を拒否する。閲覧はできる。予約取消は仕訳に影響しないため、CONFIRMED を理由とした制限は加えない。
- **トランザクションとロック**：
  - 会計決算確定は、Production 行を排他ロックで読み直し、同じトランザクションの中で Lifecycle・会計決算状態・精算の完了を判定してから CONFIRMED を保存する。
  - 予算・経費・手入力仕訳（公演に属するもの）の各操作は、書き込みトランザクションの最初に Production 行を共有ロックで読み、同じトランザクションの中で会計決算状態を確認してから書き込む。経費の行をロックする操作は、Production 行の共有ロック → 判定 → 経費の行の排他ロックの順とする。
  - メンバー精算・精算取消・チケットバック／ノルマ設定の変更（Production 行の排他ロック）と Check-in取消（共有ロック）は、既存のロックの下で判定する。
  - これにより、確定と同時に実行された会計操作が確定後に保存されることはない。ロック順は既存の規約（Production → 下位の行）に従う。予算の行のロックがないことによる同時更新の問題は D-1 の対象外とする。
- **確定後の訂正**：上記の「COMPLETEDになった後」の Adjustment Journal Entry は、D-1 の後は会計決算確定（CONFIRMED）後の訂正と読み替える。確定後の訂正手段（調整仕訳）は別途仕様化・PO承認の後に設け、それまでは確定後の訂正はできない。会計決算が OPEN の間は、COMPLETED でも通常の会計操作で訂正できる（Lifecycle による既存の制限は除く）。
- **期間 Close との関係**：会計決算確定も、Organization の Accounting Period Close とは別概念である。
- **実装の依存**：確定できる団体 Owner・団体管理者の判定は D-5 の権限判定機構に従う。D-1 は D-5 全体の完了後に着手する。

---

# Canonical Ticket Accounting Flow

```text
Reservation
    │
    └─ Price Snapshot（予約金額の確定。仕訳なし）
          │
          ▼
       当日Check In
          │
          ├─ 来場Fact：CheckInCompleted
          │
          └─ 実際に代金を受領した場合：Payment Fact
                    │
                    ▼
       入金とTicket Revenueを同時に計上
                    │
                    ▼
               Journal Entry
                    │
                    ├── Organization Scope
                    ├── Project Scope
                    └── Production Scope

会計期間末（Production決算未確定）
    → 既存の売上Journal Entryを仮売上へ振替
Production決算確定
    → 仮売上を正式な売上へ振替
```

予約成立やCheckInCompleted単独では仕訳を生成しない。標準運用の入金・売上計上は実際の代金受領を示すPayment Factに基づく。
