# StageArt Blueprint

# Accounting UI and Reporting Policy

Version : 1.6

Version 1.6（2026-12-03）：D-1（会計決算確定。設計確定、実装は未承認）を反映。会計決算の確定を Lifecycle から独立した会計決算状態（OPEN / CONFIRMED）とし、確定条件・権限・ロックの開始時点を注記した。仮売上・公演仕掛金の振替は確定条件に含めない。未マージのブランチ `docs/d1-accounting-close-design`（2026-11-25）にある本書の「Version 1.6」は旧設計であり、本版とは別物である（取り込まない）。

Version 1.4（2026-10-30）：立替経費の承認で承認金額を修正する手順を削除した。承認金額は申請金額と一致しなければならない（`ExpenseApprovalWorkflow.md` Version 1.10）。

---

# Purpose

StageArt V1の会計管理における利用者向け明細画面、Journal Entry転記、訂正、総勘定元帳、BS / PL出力、およびProduction決算確定の基本方針を定義する。

Journal Entryを会計上の正本とし、利用者向け画面はJournal Entryを直接編集するための画面ではなく、業務上理解しやすい会計明細ビューとして提供する。

団体会計における公演別売上・原価・収支と、公演会計における費目別原価・取引明細の役割分担、および公演仕掛金の会計処理は、[団体会計と公演原価の管理方針](../OrganizationAccountingAndProductionCostPolicy.md)を参照する。

---

# Accounting Entry Confirmation

会計入力など、経費承認以外の会計エントリーは、保存時に確認ダイアログを表示する。確認内容を利用者が確認して「YES」を選択した場合に保存し、会計転記が必要なエントリーについては同一処理の中でJournal Entryを生成・確定する。

通常の会計エントリーの基本Flow：

```text
会計入力
    ↓
保存操作
    ↓
内容・金額を確認するダイアログ
    ↓
YES
    ↓
入力内容を保存し、必要なJournal Entryを生成・POSTED
```

「NO」またはキャンセルの場合は保存・転記を実行せず、入力画面に戻る。確認ダイアログには、利用者が判断するために必要な金額と取引内容を表示する。

立替経費の場合：

```text
立替金申請
    ↓
承認者が内容を確認（金額は変更しない。疑義があれば差し戻し）
    ↓
「この内容で承認しますか？」
    ↓
YES
    ↓
承認確定とJournal Entry生成・POSTEDを同一処理で実行
```

経費承認における「承認しますか？」の確認ダイアログ自体を承認と会計転記の確認とする。承認後に「○○円で転記します」などの別の確認ダイアログやPosting操作を追加してはならない。

Journal Entryの訂正やProduction決算確定など、個別に確認フローが定義されている会計操作は、その操作の内容・影響を明示する確認ダイアログを使用する。確認ダイアログを重ねて表示しない。

---

# Accounting Actuals List

会計管理の「実績」画面は、総勘定元帳ではなく、劇団員・会計担当者が日常的に利用しやすい家計簿型の会計明細一覧として提供する。

基本表示：

- 日付
- 内容 / 摘要
- 費目 / 勘定科目
- 収入
- 支出
- 公演
- 入力者
- 転記状態
- 訂正状態

期間、公演、収入 / 支出等で絞り込みできる構造を基本とする。

明細を選択すると詳細を確認でき、権限を持つ利用者は修正処理へ進める。

この画面は利用者向けUIであり、Journal Entryそのものを直接編集させない。

---

# Journal Entry Correction

POSTED済みJournal Entryは直接変更・削除しない。

利用者が会計明細一覧から対象明細を選択し、変更後金額を入力して修正する。

基本Flow：

```text
会計明細を選択
    ↓
変更金額を入力
    ↓
「○○円 → △△円に修正します」
    ↓
YES
    ↓
元仕訳を反転する訂正仕訳を自動生成
    ↓
変更後金額による新規Journal Entryを自動生成
```

内部的には、元仕訳を赤仕訳で一旦打ち消し、新しい金額を黒仕訳として登録する。

利用者は赤黒仕訳を直接操作せず、修正後の金額を入力するだけとする。

元のJournal Entryは保持し、訂正後も監査可能な履歴として追跡できる。

Journal Entryの物理削除はV1では行わない。

---

# General Ledger

総勘定元帳は、日常操作用の会計明細一覧とは別に提供する。

総勘定元帳はJournal Entry / Journal Entry Lineを正本として生成し、監査・会計確認用の正式な帳簿ビューとする。

利用者が総勘定元帳上の仕訳を直接編集することはできない。

総勘定元帳では、勘定科目ごとの借方・貸方・残高を確認でき、訂正仕訳を含めた会計履歴を追跡できる。

---

# Production Closing

> **D-1（2026-12-03 設計確定、実装は未承認）**：Production の決算確定は、Lifecycle（公演完了 ACTIVE → COMPLETED）とは独立した会計決算状態（OPEN / CONFIRMED）を CONFIRMED にする操作とする（`ProductionLifecycle.md`「会計決算状態（D-1）」、`08-API/ProductionAPI.md`「Confirm Production Accounting」）。
>
> - 確定できるのは Lifecycle が COMPLETED または CANCELLED の Production で、条件は「全メンバーのチケットバック精算が完了している（不足も払い過ぎもない）」ことと、存在・権限・会計決算状態が OPEN であることだけとする。
> - 本節の基本Flowにある未収金・未払金の解消確認、仮売上・公演仕掛金の振替は、D-1 の確定条件にも確定処理にも含めない（未実装の会計処理であり、扱いは別途）。本節と「Production Closing Authority」「Production Closing Lock」の記述のうち D-1 と異なるものは、D-1 を優先する。
> - 詳細は D-1 設計書（https://github.com/nisehatakiti/StageArt/blob/review/d1-accounting-closing-docs-final/docs/handoffs/D1-AccountingClosingConfirmation-Design.md）を正とする。

Productionの決算確定は、Productionに関する未収金・未払金がすべて解消された時点で可能とする。（D-1 の確定条件には含めない。上記の注記）

基本Flow：

```text
公演終了
    ↓
未収金・未払金を確認
    ↓
入金・支払・キャンセル・免除・差額調整等を完了
    ↓
未収金・未払金 = 0
    ↓
仮売上・公演仕掛金を確認
    ↓
期末に仮売上へ振替済みの残高を確認
    ↓
公演決算確定時に仮売上を正式な売上へ振替
    ↓
公演仕掛金を売上原価へ振替
    ↓
BS / PL確認
    ↓
「この内容で決算を確定します」
    ↓
YES
    ↓
Production決算確定
```

公演終了そのものを決算確定条件とはしない。未収金・未払金が残っている場合は決算確定できない。（D-1 の確定条件には含めない。本節冒頭の注記）

Productionの決算確定はOrganization全体の会計期間Closeとは別概念とする。

Production決算の確定は、チケットバック未払い金を個人ごとに精算する公演管理「精算」（`29-ProductionSettlementScreen.md`）とは別の操作である。

決算確定時の仕掛品の振替、および確定結果の団体会計の公演別実績への反映は `OrganizationAccountingAndProductionCostPolicy.md` と `AccountingPolicy.md`「Organization Accounting and Production Cost」に従う。

会計期間末に決算未確定Productionの売上残高を仮売上へ振り替える。Check In時点では仮売上へ振り替えない。Production決算確定時に仮売上残高がある場合は正式な売上へ振り替え、公演仕掛金残高がある場合は確定対象となる残高を「売上原価／公演仕掛金」で振り替える。仕訳日はProduction決算確定日とし、元取引・対象Production・期末の仕掛計上仕訳との関連を保持する。

この振替は会計上のJournal Entryであり、団体会計の公演別売上・原価・収支を別の仕訳として転記する処理ではない。団体会計の公演別実績はJournal Entryから集計し、仕掛計上と売上原価振替を二重計上しない。

---

# Production Closing Authority

Productionの決算確定（公演の完了、ACTIVE → COMPLETED）を実行できるのは、Primary Managerのみとする（Version 1.5、2026-11-24確定、PR #8 統合）。

決算確定に至るまでの会計業務 ― 予算策定・編集、予算の確定、経費入力・編集（自分が申請者の経費に限る。他人の経費は編集できない。ExpenseApprovalWorkflow.md）、経費承認、予算実績の確定、メンバー精算等の決算・精算の最終確定 ― は、次の者が実行できる。

- Primary Manager
- 会計管理者（ACCOUNTING_MANAGERを持つ有効なProduction Delegate）
- 代理人（PARTICIPANT_MANAGERとREHEARSAL_MANAGERを併せ持つ有効なProduction Delegate）

上記以外のProduction Delegateは、これらを実行できない。

Version 1.3（2026-10-28確定）では、会計管理者と代理人もProduction決算を確定できるとしていた。Version 1.5でPrimary Managerのみに改めた。決算・精算の最終確定とProductionの完了は別の権限とし、独立した「会計完了」の状態は設けない（メンバー精算の完了後に、Primary ManagerがProductionを完了する）。

> **D-1（2026-12-03 設計確定、実装は未承認）により、本節を次のとおり改める。**
>
> - 「独立した『会計完了』の状態は設けない」は廃止する。会計決算の確定は、Lifecycle とは独立した会計決算状態（OPEN / CONFIRMED）として新設する。
> - 公演の完了（ACTIVE → COMPLETED）は従来どおり Primary Manager のみとする。これは会計決算の確定ではない。
> - 会計決算の確定（OPEN → CONFIRMED）を実行できるのは、`Settlement.Manage` を持つ Primary Manager・公演代理人・会計担当（会計管理者）と、所属団体の Owner・団体管理者とする。団体 Owner・団体管理者の判定は D-5 の権限判定機構に従い、D-1 独自の権限機構は作らない。D-1 は D-5 全体の完了後に着手する。
> - 既存の役割に、決算確定以外の権限は追加しない。

---

# Production Closing Lock

Productionの決算確定後、そのProductionに属する公演会計は完全ロックする。

決算確定後は、通常の会計入力・明細修正・Journal Entryの変更・削除・公演決算内容の再編集を行わない。

決算確定後に計上漏れ・金額誤り等が発覚した場合は、Productionの決算を開き直して修正するのではなく、Organization Accounting側で調整仕訳を行う。

調整仕訳は通常のJournal Entryとして記録し、元のProduction決算の会計履歴を変更しない。

> **D-1（2026-12-03 設計確定、実装は未承認）**：ロックは会計決算状態が CONFIRMED になった時点で始まる（公演完了 COMPLETED では始まらない）。CONFIRMED 後に拒否する操作は、予算の作成・編集・確定、経費の登録・編集・申請・取り下げ・再申請・承認（自動仕訳を含む）・却下、手入力仕訳の登録、メンバー精算・精算取消、Check-in取消（返金を含む）、チケットバック設定・ノルマ設定の変更とする（`ProductionLifecycle.md`「会計決算確定（CONFIRMED）後の制限（D-1）」）。閲覧はできる。確定の取消・再オープンは認めない。確定後の訂正は調整仕訳の方針とするが、具体的な登録・承認・監査の方法は別途仕様化して PO の承認後に実装し、それまでは確定後の訂正はできない。

---

# Production Closing Result

決算確定時点のBS / PLは、Journal Entryを正本として算出する。

決算確定時点のBS / PLを別の会計正本データとして二重管理しない。

決算確定後も、確定時点の会計状態をJournal EntryおよびProductionとの関連から再現できる構造とする。

---

# Balance Sheet

BSはA4用紙1枚程度に収まることを基本とする。

表示は左右2列とする。

```text
┌──────────────────────┬──────────────────────┐
│ 資産                 │ 負債 / 純資産         │
│                      │                      │
│ 現金                 │ 未払金               │
│ 普通預金             │ その他負債           │
│ その他資産           │ 初期純資産           │
│                      │ 当期純損益           │
└──────────────────────┴──────────────────────┘
```

具体的な科目はAccountから集計する。

---

# Profit and Loss

PLもA4用紙1枚程度に収まることを基本とする。

収益と費用を左右2列に分けて表示する。

```text
┌──────────────────────┬──────────────────────┐
│ 収益                 │ 費用                 │
│                      │                      │
│ チケット売上         │ 会場費               │
│ その他収益           │ 宣伝費               │
│                      │ 交通費               │
│                      │ 人件費               │
│                      │ その他費用           │
└──────────────────────┴──────────────────────┘
```

当期純損益は収益と費用の差額から算出し、BSの純資産側へ反映する。

---

# Initial Net Assets

Organization登録時に初期純資産を入力する。

初期純資産はAccountingの開始時点におけるOrganizationの純資産として扱う。

その後の資産・負債・収益・費用および純資産の変動は、原則としてJournal Entryから集計する。

---

# Source of Financial Statements

BS / PLおよび実績集計はJournal Entryを正本として算出する。

Actualを別の正本データとして二重管理しない。

BS / PLはAccounting AccountとJournal Entryから集計・生成する。

---

# Audit Principle

会計明細一覧は日常運用のためのUI、Journal Entryは会計Factの正本、総勘定元帳は監査・会計確認用の帳簿として役割を分離する。

POSTED済みJournal Entryを直接編集・削除せず、訂正時には赤黒による訂正仕訳を生成することで、元の会計履歴を保持する。

---

# Business Rules

- 経費承認以外の会計エントリーは、保存時に内容・金額を確認するダイアログを表示し、YESで保存および必要な会計転記を実行する。
- 経費承認は「この内容で承認しますか？」の確認ダイアログを承認と会計転記の確認として扱い、YESで承認確定とJournal Entry生成・POSTEDを一括実行する。
- 経費承認後に別の転記確認ダイアログやPosting操作を要求しない。
- NOまたはキャンセルの場合は、保存・承認・転記を実行しない。
- Journal Entry訂正およびProduction決算確定は、それぞれの操作内容・影響を明示する確認ダイアログを表示し、確認を重ねて要求しない。
- 立替経費は会計担当者が必要に応じて金額を修正して承認できる。
- 会計明細一覧は家計簿型の時系列UIとする。
- Journal Entryを利用者向け明細一覧から直接編集しない。
- POSTED済みJournal Entryは直接変更・削除しない。
- 修正は対象明細選択→変更金額入力→確認→赤黒訂正仕訳＋新規Journal Entryの生成で行う。
- 総勘定元帳をV1から提供する。
- 総勘定元帳はJournal Entryから生成し、直接編集できない。
- Production決算は未収金・未払金がすべて解消され、仮売上・公演仕掛金の決算処理を行ったうえで確定可能とする。（D-1：これらは会計決算確定の条件・処理に含めない。確定条件は全メンバーのチケットバック精算の完了のみ）
- 会計期間末に決算未確定Productionの売上残高を仮売上へ振り替え、Production決算確定時に正式な売上へ振り替える。Check In時点では仮売上への振替を行わない。（D-1 の確定処理では振替を行わない。未実装）
- Production決算の確定（公演の完了）はPrimary Managerのみとする。それまでの会計業務・決算・精算の最終確定はPrimary Manager、会計管理者、代理人が行える（Version 1.5）。（D-1：公演の完了は Primary Manager のみのまま。会計決算の確定は独立した操作とし、`Settlement.Manage` を持つ Primary Manager・公演代理人・会計担当と、所属団体の Owner・団体管理者が行う。D-5 全体の完了後に着手）
- Production決算確定後は公演会計を完全ロックする。（D-1：ロックは会計決算状態が CONFIRMED になった時点から。「Production Closing Lock」）
- 決算後の修正はProduction決算を開き直さず、Organization Accounting側の調整仕訳で行う。（D-1：確定の取消・再オープンはない。調整仕訳の詳細は別途仕様化し、それまでは確定後の訂正はできない）
- BSをA4一枚程度、資産と負債/純資産の左右2列で出力する。
- PLをA4一枚程度、収益と費用の左右2列で出力する。
- 初期純資産はOrganization登録時に入力する。
- それ以外の会計実績は原則としてJournal Entryから集計する。
- BS / PLおよびActualの正本はJournal Entryである。
