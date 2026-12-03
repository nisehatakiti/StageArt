# StageArt Blueprint

# Domain Model : Check In

Version : 2.0（2026-12-03 追記：「公演状態による制限」に D-1 会計決算確定後の Check In取消の制限を注記した。D-1 は設計確定・実装は未承認）

---

# Purpose

Check Inは、
公演当日に観客が来場し、
受付を完了したというFactを管理するDomainである。

Check Inは、
Reservationに対する来場受付を表す。

また、Check Inの完了を、
来場受付の完了を示すBusiness Eventとして利用する。仮売上への振替は会計期間末に行い、CheckInCompletedを振替契機にしない。

---

# Concept

基本構造：

Performance
  ↓
Reservation
  ↓
Check In
  ↓
CheckInCompleted
  ├──→ History
  │
  └──→ History

会計期間末（Accounting Domain）
  ↓
仮売上への振替
  ↓
Journal Entry

Check Inは、
予約そのものではない。

Reservationは、

「公演を予約した」

というFactを表す。

Check Inは、

「予約した観客が公演当日に受付を完了した」

というFactを表す。

Check InCompletedは、
受付完了というFactが成立したことを示す
Domain Eventである。

---

# Relationship

Check Inは一つのReservationに関連付けられる。

Reservation
  ↓
Check In

Check InはReservationを正本とし、
Reservationを削除・置換しない。

---

# Performance

Check Inは、
特定のPerformanceに対して実行される。

Check In時には、

受付中Performance
  =
Reservation.Performance

であることを検証する。

異なるPerformanceのReservationを
Check Inしてはならない。

---

# Check In Methods

Check Inは、
複数の受付方法に対応する。

基本的な方法：

- QR Code
- Reservation Number
- Booker Name
- Manual Selection

どの方法で受付しても、
生成されるCheck In Factは同じである。

---

# QR Check In

QR Ticketを読み取ることで、
Reservationを特定する。

基本Flow：

QR Scan
  ↓
QR Ticket Verification
  ↓
Reservation取得
  ↓
Performance Validation
  ↓
Check In
  ↓
Reservation Status
  = CHECKED_IN
  ↓
CheckInCompleted

---

# Reservation Number Check In

QR Ticketを利用できない場合、
Reservation NumberからReservationを検索して
Check Inできる。

基本Flow：

Reservation Number
  ↓
Reservation検索
  ↓
Performance Validation
  ↓
Check In
  ↓
CheckInCompleted

---

# Booker Name Check In

Booker Nameによって
Reservationを検索できる。

複数のReservationが該当する場合は、
受付担当者が対象Reservationを特定する。

氏名検索だけで
自動的にCheck Inを確定しない。

---

# Manual Selection

受付担当者は、
対象PerformanceのReservation一覧から
Reservationを選択してCheck Inできる。

---

# Check In Validation

Check Inを実行する前に、
以下を検証する。

- Reservationが存在する
- ReservationがCANCELLEDではない
- 対象Performanceが一致する
- ReservationがまだCheck Inされていない

すべての条件を満たした場合、
Check Inを実行できる。

---

# Duplicate Check In

同一Reservationに対して、
複数回Check Inを実行してはならない。

すでにCheck In済みの場合は、

「受付済み」

として扱う。

二重受付として
新しいCheck In Factを生成しない。

また、CheckInCompletedの重複処理によって受付Factを二重生成してはならない。会計仕訳の重複防止はPayment Factの一意識別情報を基準とし、後日のCheckInCompletedで計上済み取引を再計上しない。仮売上への振替仕訳は会計期間末に別途行う。

---

# Check In Status

Check Inには、
受付結果を表す状態を持たせることができる。

基本的には、

- COMPLETED
- REVERSED

を利用する。

---

# Completed

COMPLETEDは、
受付が正常に完了した状態。

Check In完了時に設定する。

COMPLETEDとなった時点で、
CheckInCompletedを発行する。

---

# Reversed

REVERSEDは、
誤受付などにより、
管理権限を持つPersonが
受付を取り消した状態。

物理削除は行わない。

---

# Check In Reversal

誤ったReservationを受付してしまった場合、
管理権限を持つPersonは
Check Inを取り消すことができる。

基本Flow：

COMPLETED
  ↓
REVERSED

Check Inを取り消しても、
過去に発生したCheck In Factを
物理削除しない。

Reservationの状態については、
Reservation Domainのルールに従って更新する。

会計連携済みの場合は、
Accounting Domain側の
取消・修正処理を実行する。

Check In Domain自身が
Journal Entryを直接変更・削除しない。

---

# Check In Operator

Check Inには、
受付を実行したPersonを記録する。

基本情報：

- Checked In By
- Checked In At

Checked In Byは、
観客本人ではなく、
受付業務を実行したPersonを表す。

---

# Reception Staff

受付を行うPersonは、
適切な受付権限を持つ必要がある。

Organization Administratorは、
自身のOrganizationについて
全権限を持つ。

その他のPersonについては、
RoleおよびProduction単位の権限に従う。

---

# Reception Scope

受付担当者は、
担当するProduction / Performanceの
Reservationを対象としてCheck Inする。

他のOrganizationや
権限のないProductionのReservationを
Check Inしてはならない。

---

# Guest Count

Check Inは、
Reservation単位で行う。

ReservationのGuest Countが複数であっても、
Version 1.0では
同行者を個別にCheck Inしない。

例えば、

Reservation
  Guest Count = 3

の場合、

Check In
  = 1件

として扱う。

ただし、売上金額とチケットバック枚数は
Guest Countの人数分（この例では3枚）として数える
（「Revenue and Guest Count」「Check In and Ticket Back」を参照）。

---

# Companion

Companionは、
Check In Domainでは管理しない。

同行者を個別Personとして
Check In対象にしない。

複数名の来場については、
ReservationのGuest Countを利用する。

---

# Check In Time

Check Inには、
実際に受付を完了した日時を記録する。

Checked In Atは、
受付Factの発生日時である。

Reservation Created Atとは異なる。

---

# Check In Date

Check In Dateは、
受付を実施した日時から算出できる。

Check In Dateを
独立した正本として重複管理しない。

---

# Check In and Reservation

Reservationは予約Factである。

Check Inは来場受付Factである。

基本的な関係：

Reservation
  Status = RESERVED

↓

Check In

↓

Reservation
  Status = CHECKED_IN

Check Inが完了した場合、
Reservation StatusをCHECKED_INへ変更する。

---

# Check In and QR Ticket

QR Ticketは、
Check Inを行うための識別・認証手段である。

QR Ticket自体がCheck In Factではない。

基本構造：

QR Ticket
  ↓
Reservation
  ↓
Check In

---

# Check In and History

Check In完了時に、
CheckInCompletedを発行する。

History Domainは、
このEventを利用して
観劇履歴を生成できる。

基本Flow：

Check In
  ↓
CheckInCompleted
  ↓
History
  ↓
Audience History

---

# Check In and Accounting

CheckInCompletedは来場受付完了を示すDomain Eventであり、それ単独では入金・売上仕訳や仮売上振替仕訳を生成しない。入金・Ticket Revenueの計上根拠は、実際に代金を受領したことを示すPayment Factとする。

標準の当日受付では、受付で代金を受領することとCheck Inが同時に発生するため、Payment Factに基づいて入金とTicket Revenueを同時に計上する。スタッフ事前集金では、受付担当者がスタッフから現金を受領しReservationの支払済みを確定した時点でPayment Factを記録して計上する。後日のCheckInCompletedは来場記録のみとし、再計上しない。

基本Flow：

実際の代金受領
  ↓
Payment Fact
  ↓
入金・Ticket Revenueの同時計上（Journal Entry / Journal Entry Line）

会計期間末：決算未確定Productionの既存売上残高を仮売上へ振替

Production決算確定時：仮売上を正式な売上へ振替

予約時点では、標準フローの売上・入金・未収金を計上しない。

---

# Ticket Revenue Recognition

仮売上への振替はCheckInCompletedを契機として生成しない。会計期間末に、決算未確定Productionに関連する売上残高を対象として振替仕訳を生成する。

Revenue Recognitionは、
Check In Domain自身がJournal Entryを
直接生成する責務を持たない。

Check In Domainは、

CheckInCompleted

というEventを発行する。

Accounting DomainはCheckInCompletedを受付Factとして利用できるが、このEventを直接の仮売上振替契機にしない。仮売上への振替は会計期間末に行う。

---

# Revenue Amount

Ticket Revenue Recognitionに利用する金額は、
Reservationの予約時点の取引価格を利用する。

Ticketの現在価格を参照して、
過去のReservationの売上金額を
再計算してはならない。

例えば、

Ticket
  一般 3,000円

予約後に、

Ticket
  一般 3,500円

へ変更された場合でも、

Check Inされた既存Reservationの売上
  = 3,000円

とする。

---

# Revenue and Guest Count

Guest Countが複数の場合、
Reservationに記録された
予約時点の単価（Price Snapshot）と
予約枚数（Guest Count）から
売上金額を求める。

売上金額
  = Reservation.Price Snapshot × Reservation.Guest Count

例えば、

予約時点
  Ticket Price = 3,000円
  Guest Count = 3

で予約した後、
Ticket Priceが3,500円へ変更されても、

売上金額
  = 3,000円 × 3 = 9,000円

とする。

Ticketの現在Priceを使って

Ticket.Price × Guest Count
  = 3,500円 × 3 = 10,500円

と再計算してはならない。

（PR #7 会計仕様確定 2026-11-10）

---

# Check In and Ticket Back

Check Inの操作はReservation単位（Guest Countが複数でもCheck In = 1件）だが、
チケットバックの枚数は
実際にCHECKED_INとなったReservationの
Guest Countの合計で数える。

- CHECKED_INのReservationだけを対象とする。
- Guest Count = 3のReservationがCHECKED_INなら3枚とする。
- NO_SHOW・CANCELLED・RESERVEDのReservationは0枚とする。
- 扱い（attributedPersonId）ごと、Ticket種別ごとに集計する。
- 1枚あたりの単価は、そのReservationのPrice Snapshotを使う。
  Ticketの現在Priceは使わない。

計算方式の詳細はProductionSettlementScreen.md（Chapter 29）を参照。

公演全体のQuota（ノルマ）判定に使う販売実績は、
チケットバックとは別の集計であり、
本項の変更対象ではない。

---

# Journal Entry

Accounting Domainは、
CheckInCompletedそのものを仮売上振替仕訳の契機としてはならない。会計期間末に、決算未確定Productionの売上残高を仮売上へ振り替える。

例えば、

Ticket Revenue
  3,000円

の場合、

借方：
  現金等       3,000円

貸方：
  チケット売上 3,000円

という仕訳を生成できる。

具体的な勘定科目、
決済手段、
税区分などはAccounting Domainで定義する。

Check In Domainは
勘定科目を直接管理しない。

---

# Journal Entry Line

Journal Entryは、
費目ごとにJournal Entry Lineを持つ。

例えば、

Payment Factに基づく入金・売上計上の例：

Journal Entry
  ↓
Journal Entry Line
  ├── 現金等       3,000円（借方）
  └── チケット売上 3,000円（貸方）

仮売上への振替は、この元の売上Journal Entryを会計期間末に別途振り替える。

貸借は、
Journal Entry Lineの
Debit / Credit Flagによって表現する。

Check In Domainは、
Journal Entry Lineの構造を
直接管理しない。

---

# Accounting Link

Check Inと会計連携の関係を追跡できるよう、
Accounting Domain側で
Check InまたはCheckInCompletedとの
関連情報を保持する。

これにより、

「このチケット売上の仕訳は、
どのCheck Inから生成されたか」

を追跡できる。

---

# Duplicate Accounting

同一Payment Factを複数回処理して、入金・チケット売上を二重計上してはならない。Accounting DomainはPayment Factの一意識別情報を利用してIdempotentに処理する。

CheckInCompletedについても受付Factを重複生成してはならないが、これは入金・売上仕訳の正本キーとは別である。スタッフ事前集金フローでは、先行するPayment Factで計上済みのため、後日のCheckInCompletedから新しいJournal Entryを生成しない。

会計期間末の仮売上振替は、対象Productionと振替対象の既存売上Journal Entryを基に一意に処理し、同じ残高を重複して振り替えない。

---

# Accounting Reversal

Check InがREVERSEDとなった場合、Accounting Domainは来場Factの取消を処理する。ただし、入金・売上仕訳はPayment Factに基づくため、Check Inの取消だけでPayment Factや売上仕訳を自動削除しない。返金・取引取消が実際に発生した場合は、Accounting Domainが関連するPayment Factおよび既存仕訳を確認し、Reversal / Adjustmentを記録する。

基本Flow：

Payment Fact → 入金・Ticket Revenueの計上

CheckInCompleted → 来場受付Fact

CheckInReversed → 来場受付Factの取消・修正判断

返金・取引取消が発生した場合 → Accounting Reversal / Adjustment

Accounting側の取消方法は、
Journal Entry Domainのルールに従う。

Check In Domainは、
既存Journal Entryを直接変更しない。

---

# Accounting Boundary

Check In DomainとAccounting Domainの責務を分離する。

Check In Domain：

- 来場受付
- Check In状態
- Check In Operator
- Check In日時
- CheckInCompleted Event

Accounting Domain：

- 売上認識
- 勘定科目
- Journal Entry
- Journal Entry Line
- Debit / Credit
- 会計取消
- 会計集計

---

# Check In and Budget

Payment Factに基づいて計上されたTicket RevenueはJournal Entryを通じてProductionの予実管理へ連携できる。Check In自体が売上や仮売上を生成するわけではない。

基本構造：

Budget
  ↓
Production
  ↓
Payment Fact
  ↓
Ticket Revenue Journal Entry
  ↓
会計期間末の仮売上振替（必要な場合）
  ↓
Actual

BudgetとActualの比較は、
Accounting / Budget Domainで管理する。

Check In Domainは、
予算情報を管理しない。

---

# Audience History

観劇履歴の対象者は、
ReservationのBookerを基本とする。

BookerがStageArtユーザーとして登録されている場合、
そのPersonの観劇履歴として表示できる。

一般観客がStageArtの
Internal Portalを利用する必要はない。

ただし、
ユーザー登録してチケットを予約したPersonは、
自身の観劇履歴を確認できる。

---

# Check In and Attendance

Rehearsal Attendanceとは
別のDomainである。

Rehearsal Attendance：

「稽古に参加する予定」

Check In：

「公演当日に来場受付を完了した」

両者を混同しない。

---

# Check In and Ticket

Ticketは、
Productionにおける販売条件である。

Check Inは、
Reservationに対する来場受付である。

基本構造：

Production
  ↓
Ticket
  ↓
Reservation
  ↓
Check In（来場受付Fact）

Ticket Revenueの計上はPayment Factに基づく別の会計連携であり、Check In自体が売上を生成するわけではない。

Check InはTicketそのものを
状態変更するものではない。

---

# Check In Result

受付完了時に、
受付担当者へ結果を表示する。

例えば、

- 受付完了
- 受付済み
- キャンセル済み
- 別公演回の予約
- 予約が存在しない

など。

表示内容はUI / Application Layerで定義する。

---

# Error Handling

Check Inできない場合は、
Reservationを変更しない。

例えば、

CANCELLED
  ↓
Check In Attempt
  ↓
Rejected

とする。

Rejectedされた処理は、
正常なCheck In Factとして記録しない。

必要に応じて、
Security / Audit Logで追跡する。

---

# Mobile

Check Inは、
公演当日の受付業務で利用されるため、
Mobile Firstで設計する。

特に、

- QR Scan
- Reservation Search
- Check In
- Check In Result

をスマートフォンで
簡単に操作できるようにする。

---

# QR Scanner

QR Scanは、
スマートフォンまたはタブレットなどの
カメラから利用できる。

QR Scanner自体は、
Check In Domainではなく
UI / Infrastructureの責務とする。

---

# Search

受付担当者は、
QR以外にもReservationを検索できる。

基本的な検索条件：

- Reservation Number
- Booker Name

将来的には、

- Email
- Ticket Type
- その他予約情報

などへ拡張できる。

---

# Reception Screen

受付画面では、
対象Performanceを明確に表示する。

例えば、

本日 14:00公演

を選択した状態で受付を行う。

これにより、
別PerformanceのReservationを
誤って受付することを防止する。

---

# Audit

Check Inには、
受付操作を追跡できるよう監査情報を保持する。

基本情報：

- Checked In By
- Checked In At
- Created At
- Updated At

また、
会計連携についてはAccounting Domain側で
Check Inとの関連を追跡する。

---

# Privacy

受付画面には、
必要なReservation情報だけを表示する。

観客の個人情報を
権限のないPersonへ公開してはならない。

特に、

- Booker Name
- Contact Information
- Reservation Memo

などは、
受付業務に必要な範囲でのみ表示する。

---

# Business Rules

- Check Inは来場受付というFactである。
- Reservationは予約Factである。
- ReservationとCheck Inを分離する。
- Check InはReservationに関連付けられる。
- Check In時にPerformanceを検証する。
- 異なるPerformanceのReservationをCheck Inできない。
- QR CodeによるCheck Inを許可する。
- Reservation NumberによるCheck Inを許可する。
- Booker Nameによる検索・Check Inを許可する。
- Reservation一覧からのManual Check Inを許可する。
- QR Check InとManual Check Inは同じCheck In Factとして扱う。
- CANCELLEDのReservationはCheck Inできない。
- CHECKED_IN済みのReservationを二重Check Inしない。
- Check In完了時にReservation StatusをCHECKED_INへ変更する。
- Check In完了時にCheckInCompletedを発行する。
- CheckInCompletedをHistory生成の契機として利用できる。
- CheckInCompletedを来場受付Factとして利用する。売上・入金はPayment Factを根拠として計上し、仮売上への振替は会計期間末に行う。
- 予約時点ではチケット売上を会計計上しない。
- Check In完了時点では仮売上へ振り替えない。会計期間末に仮売上へ振り替え、Production決算確定時に正式な売上へ振り替える。
- 売上金額はReservationの予約時点の取引価格を利用する。
- Ticketの現在価格を過去Reservationの売上計算に利用しない。
- 売上金額はReservation.Price Snapshot（予約時点の単価）× Guest Count（予約枚数）とする。Ticketの現在PriceとGuest Countから売上金額を再構成しない。
- チケットバック枚数はCHECKED_INとなったReservationのGuest Countの合計とし、NO_SHOW・CANCELLEDは含めない。単価はPrice Snapshotを使う。
- Accounting DomainはCheckInCompletedを来場受付Factとして参照できる。入金・Ticket Revenueの計上根拠はPayment Factとし、仮売上への振替仕訳は会計期間末に生成する。
- Check In Domain自身がJournal Entryを直接生成しない。
- Check In Domain自身が勘定科目を管理しない。
- Journal Entry LineはAccounting Domainで管理する。
- Journal Entry Lineは費目ごとに分ける。
- Journal Entry Lineの貸借はDebit / Credit Flagで管理する。
- 同一Payment Factから入金・売上仕訳を二重生成しない。後日のCheckInCompletedで計上済み取引を再計上しない。
- Accounting処理はIdempotentに実行する。
- Check Inを取り消した場合、会計計上済みであればAccounting Domainへ取消・修正を連携する。
- Check In DomainはJournal Entryを直接変更・削除しない。
- Check Inによる売上実績は将来的にProductionの予実管理へ連携できる。
- Check InはRehearsal Attendanceとは別のDomainである。
- Check InはTicketの販売状態を直接変更しない。
- Guest Countが複数でもVersion 1.0では同行者を個別管理しない。
- CompanionをCheck In Domainで管理しない。
- Check InはMobile Firstで利用できるようにする。
- Check Inには適切な権限が必要である。
- 個人情報の表示は権限と必要性に基づいて制限する。

---

# Domain Events

Check Inに関する主なDomain Event：

- CheckInCompleted
- CheckInReversed

CheckInCompletedは来場受付FactとしてHistory等に利用できる。標準の当日受付では代金受領も同時に発生するため、別途記録するPayment Factと関連付けられる。ただし、CheckInCompleted単独を売上認識・仕訳生成の契機にはしない。スタッフ事前集金フローではPayment Factが先行し、後日のCheckInCompletedは来場記録のみとする。

CheckInReversedは来場受付Factの取消・修正判断に利用する。返金や取引取消に伴う会計処理は、実際の返金・取消Factに基づきAccounting Domainで行う。

公演状態による制限（PR #7 レビュー R5）：CANCELLED・COMPLETED・ARCHIVEDのProductionでは、Check In・当日券・NO_SHOW・attribution変更・人数減を受け付けない。Check In取消（返金あり・なし）は、来場済みの客に返金するため、CANCELLEDのProductionでは受け付け、精算が締まったCOMPLETED・ARCHIVEDでは受け付けない。詳細は `ProductionLifecycle.md`「公演活動の制限」を正とする。

> **D-1（2026-12-03 設計確定、実装は未承認。D-5 の権限判定機構の実装後に実装）**：上記は現行の制限である。D-1 では次のとおりとする（詳細は `ProductionLifecycle.md`「会計決算確定（CONFIRMED）後の制限（D-1）」と D-1 設計書 §11.1：https://github.com/nisehatakiti/StageArt/blob/review/d1-accounting-closing-design-v3/docs/handoffs/D1-AccountingClosingConfirmation-Design.md ）。
>
> - 会計決算状態が CONFIRMED の Production では、Check In取消（返金あり・なし）を 409 `stageart_production_accounting_confirmed` で拒否する。CANCELLED の Production も対象とする。取消はチケット入金の逆仕訳を作り、確定チケットバック額も変えるためである。
>   - 優先順位：COMPLETED かつ CONFIRMED では、Lifecycle による既存の判定が先に当たり、409 `stageart_production_closed` を返す。CANCELLED かつ CONFIRMED では、会計決算確定による拒否として 409 `stageart_production_accounting_confirmed` を返す（D-1 設計書 §11.1）。
> - 判定は、Check In取消の処理が Production 行を共有ロックで取得した後、同じトランザクションの中で会計決算状態を確認して行う。
> - 会計決算状態が OPEN の CANCELLED の Production では、上記の現行どおり Check In取消を受け付ける。COMPLETED・ARCHIVED では現行どおり受け付けない。
> - D-1 の後、COMPLETED は「公演完了」を意味し、精算が締まった状態は会計決算状態の CONFIRMED で表す。ARCHIVED への遷移は D-1 で廃止し、既存データの読み込みのため値だけを残す。
> - Check In・当日券・NO_SHOW・attribution変更・人数減の Lifecycle による制限は変えない。予約取消に CONFIRMED を理由とした制限は加えない。
> - 本書の「Production決算確定時に仮売上を正式な売上へ振り替える」処理は、D-1 の会計決算確定の条件・処理に含めない（`AccountingUIAndReportingPolicy.md`「Production Closing」の D-1 注記）。

---

# Design Decisions

Check Inは、
公演当日の来場受付というFactを表す。

ReservationとCheck Inを分離することで、

「予約した」

と

「実際に来場して受付した」

を明確に区別する。

QR TicketはCheck Inの手段であり、
Check Inそのものではない。

QR Check In、
Reservation Number Check In、
Booker Nameによる検索、
Manual Check Inのいずれも、
最終的には同じReservationに対する
Check Inとして扱う。

Check InはReservation単位で行う。

Version 1.0では、
同行者を個別Personとして管理しない。

---

# Accounting Design

StageArtでは、Reservationは予約Fact、CheckInCompletedは来場受付Fact、Payment Factは実際の代金受領Factとして区別する。標準の当日受付では代金受領とCheck Inが同時に発生するため、Payment Factに基づいて入金とTicket Revenueを同時に計上する。スタッフ事前集金フローでは受付担当者への現金引き渡しと入金確定時にPayment Factを記録し、後日のCheckInCompletedでは再計上しない。

会計期間末には、決算未確定Productionの既存売上残高を仮売上へ振り替える。Production決算確定時に仮売上を正式な売上へ振り替える。これらは既存仕訳の振替であり、新たな売上認識ではない。

基本構造：

実際の代金受領
  ↓
Payment Fact
  ↓
入金・Ticket Revenueの同時計上（Journal Entry / Journal Entry Line）

会計期間末：既存売上Journal Entryを仮売上へ振替

Production決算確定時：仮売上を正式な売上へ振替

この仕組みにより、
公演終了後に、

Budget
  ↓
Actual
  ↓
Variance

という予実管理へ
チケット売上を連携できる。

---

# Future

将来的に以下へ対応できる。

- 入場時刻の詳細分析
- 再入場
- 途中退場
- 同行者単位の受付
- 座席情報との連携
- 入場ゲート管理
- 複数受付端末
- オフライン受付
- 受付端末同期
- 入場者数リアルタイム集計
- QR不正利用検知
- 受付ログ分析
- Ticket Revenueの詳細分析
- 決済手段別売上
- 税区分別売上
- 公演別売上集計
- Production別予実分析

ただし、
将来機能を追加する場合も、
Reservation、
Check In、
Accountingの責務を分離する。

---

# Design Principles

- Check Inは来場受付Factである。
- Reservationは予約Factである。
- ReservationとCheck Inを分離する。
- QR TicketはCheck Inの手段である。
- QR TicketをCheck In Factとして扱わない。
- QR Check InとManual Check Inを同じFactとして扱う。
- Check In時にPerformanceを検証する。
- CANCELLEDのReservationはCheck Inできない。
- 二重Check Inを発生させない。
- Check InはReservation単位で行う。
- Guest CountとCheck Inを同行者単位に分解しない。
- CompanionをVersion 1.0では管理しない。
- CheckInCompletedをHistory生成の契機として利用する。
- CheckInCompletedを来場受付Factとして利用する。売上・入金はPayment Factを根拠として計上し、仮売上への振替は会計期間末に行う。
- 予約時点ではチケット売上を会計計上しない。
- Check In完了時点では仮売上への振替仕訳を生成しない。
- 会計期間末に、決算未確定Productionの売上残高を仮売上へ振り替える。
- Production決算確定時に仮売上を正式な売上へ振り替える。
- Check In DomainとAccounting Domainの責務を分離する。
- Check In Domainが勘定科目やJournal Entryを直接管理しない。
- 同一Payment Factから二重仕訳を生成しない。後日のCheckInCompletedで計上済み取引を再計上しない。
- 会計処理はIdempotentにする。
- 会計取消はAccounting Domainで処理する。
- Ticket Revenueを将来の公演予実管理へ連携できる構造とする。
- 一般観客にInternal Portalへの参加を要求しない。
- Check InはMobile Firstで設計する。
- Check Inには適切な権限を要求する。
- 個人情報を必要最小限で扱う。
- Blueprintを唯一の設計基準とする。
