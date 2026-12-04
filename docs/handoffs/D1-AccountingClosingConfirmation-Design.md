# D-1 最終詳細設計書：会計決算確定（Accounting Closing Confirmation）

- 作成日：2026-12-03
- 改訂：
  - 2026-12-03 第2版。PO確定事項 U-1・U-3・U-6・U-9・U-10 を反映
  - 2026-12-03 第3版（v3）。PO最終判断 P-1（日時は既存の UTC 保存方式を維持。U-3 の D-1 への適用を置き換え）・P-2（CONFIRMED 後はノルマ設定も変更禁止）を反映
  - 2026-12-03 v3 追補（GitHub レビュー用コミット `9644a91` の後のローカル更新）。エラーコード表記の統一、U-5（§8.3.1）・U-7（§11.2）・D-5 依存（§5.2）・旧 D-1 ブランチの扱い（§15.4）・関連文書の整備状況（§15.2）を反映
  - 2026-12-03 v3 追補（続き、ローカル更新）。追加9文書の整合と最終整合レビュー後の修正（§15.2）、旧ブランチの変更文書の確認結果（§15.4）を記録。仕様の変更はない
  - 2026-12-04 更新（レビュー用ブランチ `review/d1-accounting-closing-docs-final` の `47f4a69` の後）。D-5 の定義（名称案「会計情報の閲覧権限整備」）と「D-5 の権限判定機構」の指す範囲を §5.2 に明記。PO決定（2026-12-04）により、D-1 は D-5 全体の完了後に着手することを §5.2・§13.1（U-8）・§15.1・§15.3・付録に反映（2026-12-03 時点の「D-5 の権限判定機構の利用可能後」を置き換え）。関連文書の D-1 着手条件の表記を同じ内容に揃え、関連文書から本書へのリンクを本ブランチに統一した。D-1 の機能仕様・確定条件の変更はない
  - 2026-12-04 更新（続き）。D-5 の正式名称の確定（2026-12-04 PO決定）を §5.2・付録に反映し、2026-12-02 の PO 決定記録への参照を「根拠となるPO決定」と §5.2 に追加した。仕様の変更はない
- 状態：**設計書 v3（PO承認済み仕様 Q-A〜Q-C、U-1・U-6・U-9・U-10、P-1・P-2 を反映）。実装は未承認**
- 照合したコード：`feature/user-account-identity` `5977d1c6b6b27ba143a9b10e5d6e3f07ca36ffbc`
- 根拠となるPO決定：
  - 「StageArt 追加仕様最終決定書」（2026-12-02）。決定記録：[AdditionalSpecification-PODecisionRecord-2026-12-02.md](AdditionalSpecification-PODecisionRecord-2026-12-02.md)（原文を付録に収録）
  - 「D-1 詳細設計書（修正版・レビュー反映）」
  - 「D-1 最終詳細設計書の作成指示」（Q-A〜Q-C）
  - 「D-1最終詳細設計書の修正指示」（U-1・U-3・U-6・U-9・U-10）
  - 「D-1会計締め確定 設計書 v3 作業指示」（P-1・P-2）

本書の記号：

- 【PO確定】：PO承認済みの確定仕様
- 【事実】：上記コミットのコード・文書で確認できたこと（ファイル:行）
- 【設計】：本書で定め、実装時に対応する設計事項
- 【追加調査】：実装時またはデータ確認時に追加の調査が必要な事項
- 【PO判断】：POの判断が必要な事項
- 【未確認】：今回確認できなかったこと。推測で補完しない（第1版の表記。§15.3 で上記の区分に分類し直している）

> 本書の作成は D-1 の実装承認ではない。実装・ブランチ作成・DB変更・commit・push・Dev反映は、別途POの明示承認後に行う。

---

## 1. 目的・背景

### 1.1 目的

公演終了（COMPLETED）後も必要な会計処理を続けられるようにし、精算が完了した段階で、会計決算を公演Lifecycleとは独立した操作として確定する。確定後は通常の会計変更を禁止する。あわせて、PO方針により公演のアーカイブ機能を廃止する（2段階）。

### 1.2 背景（現状）

- 【事実】現在のコードは、公演Lifecycleの COMPLETED を「決算完了」と同一視している。
  - `ProductionClosedException`（`plugin/src/Application/Production/ProductionClosedException.php` L14〜27）：COMPLETED（決算完了）と ARCHIVED を `SETTLED` として精算・精算取消・チケットバック設定変更を 409 で拒否する。
  - `ListOrganizationProductionResultsUseCase` L34〜35, L137：`closing_confirmed` を「COMPLETED または ARCHIVED」で判定する。
  - `ProductionLifecycle.md`「Completion Rule」「公演活動の制限」：COMPLETED＝決算完了、精算が締まった状態。
- 【事実】一方、予算・経費・手入力仕訳の各UseCaseは公演Lifecycleを参照しておらず、COMPLETED 後も操作できる（2026-12-02 調査報告 C）。
- PO決定（2026-12-02）により、「公演完了」と「会計決算確定」を分離し、決算確定後のみ会計をロックする。

---

## 2. 対象範囲・対象外

### 2.1 対象

1. 会計決算状態（OPEN / CONFIRMED）の新設（DB・Domain・API・UI）
2. 決算確定操作 `PATCH /productions/{id}/accounting/confirm`
3. CONFIRMED 後の会計変更操作の拒否（§8）
4. 精算・精算取消の拒否条件を Lifecycle（COMPLETED）から会計決算状態（CONFIRMED）へ変更（§9）
5. CONFIRMED 後の受付取消（Check-in取消）の拒否（§11）、チケットバック設定・ノルマ設定の変更の拒否（§8.5、U-10・P-2）
6. `closing_confirmed` の判定元の変更
7. アーカイブ操作の廃止（第1段階、§10）
8. スキーマ移行時の既存公演の OPEN 初期化（§12）

### 2.2 対象外（今回作らない）

- 決算確定の取消・再オープン
- 調整仕訳（決算確定後の訂正手段）および将来用の暫定的な迂回機能
- 新しい権限・役割
- 経費支払い（SETTLED）
- 新しい公演Lifecycle
- アーカイブ廃止の第2段階（`ProductionStatus::ARCHIVED` の削除。データ確認後に別途）
- 既存データの CONFIRMED 化（PO指定後の別手順）
- Dev・本番DBの読み取り、データ削除・変更
- 別ドメインの ARCHIVED（OrganizationStatus、ProjectStatus、BudgetStatus、TicketStatus、Timetable 等）
- 関連設計文書の一括改訂（§15.2 に一覧化のみ）
- 分割精算後の払い過ぎを解消する新機能、および不整合を無視して確定する例外（U-6）
- 仮売上・公演仕掛金の振替、その他 `AccountingUIAndReportingPolicy.md` の決算処理を確定条件に加えること（U-9）
- StageArt 全体の JST 移行（調査・設計・実装、既存データの変換、API・UI への影響調査）。将来の独立した設計課題とする（P-1、§6.2.4）
- PHP 既定タイムゾーンの変更、既存の日時列の保存方式の変更（P-1）
- チケットバック設定・ノルマ設定以外の公演情報の変更制限（U-10・P-2 の範囲外）
- チケットバック設定・ノルマ設定の新しい変更機能や例外的な変更経路（P-2）

---

## 3. 状態設計

### 3.1 会計決算状態

| 状態 | 意味 | 遷移 |
|---|---|---|
| OPEN | 決算未確定。通常の会計操作が可能 | 初期状態。CONFIRMED へのみ遷移 |
| CONFIRMED | 決算確定済み。通常の会計変更を禁止、閲覧は可能 | 終端（取消・再オープンなし） |

- 【設計】Production 集約に会計決算状態を値として保持する（`AccountingClosingStatus` 相当の値オブジェクト、`OPEN` / `CONFIRMED`）。Lifecycle の `ProductionStatus` とは別フィールドとし、互いの遷移で自動変更しない。
  - 公演の COMPLETED / CANCELLED 遷移で CONFIRMED にしない。
  - CONFIRMED にしても Lifecycle は変えない。
- 【設計】Domain 操作 `confirmAccounting(PersonId $by, DateTimeImmutable $at)`：
  - Lifecycle が COMPLETED または CANCELLED 以外なら拒否
  - 既に CONFIRMED なら拒否
  - 成功時に状態・確定日時・確定者を設定
  - 精算完了の判定は Application 層（§4）で行う（既存の完了ガードと同じ構成）
- 【設計】集約の再構成（Repository からの読み込み）では状態をそのまま復元する。

### 3.2 公演Lifecycleとの関係

| Lifecycle | 決算確定 | 備考 |
|---|---|---|
| PLANNING | 不可 | |
| ACTIVE | 不可 | |
| COMPLETED | 可 | |
| CANCELLED | 可 | 【事実】現在 CANCELLED は決算完了（COMPLETED）できず、精算を締める操作がない（`ProductionLifecycle.md`「決算完了の精算条件」）。本設計で締める手段ができる |
| ARCHIVED | 不可 | 廃止予定の状態（§10）。確定可能な状態として扱わない |

---

## 4. 決算確定条件

以下をすべて満たす場合のみ確定する。判定順も以下とする。

| # | 条件 | 不成立時 |
|---|---|---|
| 1 | 対象公演が存在する | 404 `stageart_production_not_found`（既存コード） |
| 2 | 操作者が決算確定権限を持つ（§5） | 403 `stageart_production_access_denied`（既存コード） |
| 3 | Lifecycle が COMPLETED または CANCELLED | 409（コード名は §7.3） |
| 4 | 会計決算状態が OPEN | 409（コード名は §7.3） |
| 5 | 全員のチケットバック精算が完了している（不足なし・払い過ぎなし。U-1） | 422（§7.3） |

- 【PO確定 U-9】確定条件は上記5条件だけとする。`AccountingUIAndReportingPolicy.md` に記載された仮売上・公演仕掛金の振替、未収金・未払金の解消確認などの会計処理は、D-1 の確定条件にも確定処理にも加えない。将来機能として先回りした拡張もしない。

- 【設計】#3〜#5 は Production 行の排他ロック（`findByIdForUpdate`）の下、同一トランザクション内で読み直した値で判定する（`ProductionLifecycle.md`「Production単位のロック規約」と同じ方式）。精算・精算取消（排他ロック）、Check-in取消（共有ロック）と待ち合わせ、先に確定した方の結果を後の処理が読む。
- 【事実】#5 の判定材料は既存の `CompleteProductionUseCase::guardSettlementComplete`（L148〜181）にある。
  - `ProductionSettlementCalculator::confirmedTicketBackAmountsByMember` で確定額を求める。
  - `SettlementRepositoryInterface::findByProductionId` で精算済み額を求める。
  - 不足があれば `ProductionSettlementIncompleteException`、払い過ぎがあれば `ProductionSettlementOverpaidException`。
- 【設計】#5 はこの判定を共通化（例：`ProductionSettlementCompletenessGuard`）し、公演完了と決算確定の両方から同じ計算を使う。新しい精算計算ロジックは作らない。共通化は、既存メソッドを呼び出し元から切り出す移動に限り、判定内容（対象メンバー＝確定額のあるメンバーと精算記録のあるメンバーの和集合、比較方法、例外の種類と順序）は変えない。
- 【PO確定 U-1】#5「全員の精算が完了」は、次をすべて満たすことをいう。既存の公演完了の判定と同じ条件である。
  - 対象公演の全員の精算が完了している
  - 精算額に不足がない（精算済み額 ＜ 確定額 のメンバーがいない → いれば `ProductionSettlementIncompleteException`）
  - 精算額に払い過ぎがない（精算済み額 ＞ 確定額 のメンバーがいない → いれば `ProductionSettlementOverpaidException`）
  - 既存の完了判定（`guardSettlementComplete`）の条件を満たしている
- 【PO確定 U-6】分割精算の結果、払い過ぎが発生し、現在の操作（最後の1回分の精算取消と再精算）では金額を一致させられない公演は、決算確定を認めない。
  - `accounting_status` は OPEN のまま残る。
  - 不整合を無視して確定する例外（強制確定、権限者による上書き等）を設けない。
  - 払い過ぎを解消する新機能は作らない（§9「既知の制約」）。

---

## 5. 権限設計

### 5.1 決算確定できる者

| 対象 | 判定 | 根拠 |
|---|---|---|
| 公演管理者（PrimaryManager） | `canForProduction(…, Settlement.Manage)` | 【事実】PrimaryManager は全 capability を持つ（`ProductionAuthorizationService::hasProductionCapability`） |
| 公演代理人 | 同上 | 【事実】`PROXY_MANAGER_CAPABILITIES` に `Settlement.Manage`（`ProductionAuthorizationService.php` L328〜333） |
| 会計担当（ACCOUNTING_MANAGER） | 同上 | 【事実】`RolePermissions` で `Settlement.Manage` を付与（`SettlementCapability.php` L7〜15） |
| 対象団体の Owner | 公演の所属団体で `RoleKey::OWNER` | D-5 で共通化する団体所属判定を使う |
| 対象団体の管理者 | 公演の所属団体で `RoleKey::ORGANIZATION_MANAGER` | 同上 |

- 【設計】判定は Application 層の1メソッドにまとめる（例：`ProductionAuthorizationService::canConfirmAccounting`）。内容は「`Settlement.Manage` を持つ」または「所属団体の OWNER / ORGANIZATION_MANAGER である」とする。
- 【設計】既存役割に決算確定以外の権限を追加しない。`Settlement.Manage` の付与範囲、`RolePermissions`、`PROXY_MANAGER_CAPABILITIES` は変更しない。団体の役割には「決算確定」だけを、この判定メソッドの中で認める。
- 【事実】公演完了（ACTIVE→COMPLETED）は PrimaryManager のみ（`canCompleteProduction`、L344〜347）。本設計はこれを変更しない。
### 5.2 D-5 への依存（PO確定、2026-12-03・2026-12-04）

- 【PO確定】D-5 の内容は「追加仕様決定書」「追加仕様最終決定書」（2026-12-02）の D-5「団体Owner・団体管理者の会計閲覧」による（正式名称は「会計情報の閲覧権限整備」。2026-12-04 PO確定。決定記録 [AdditionalSpecification-PODecisionRecord-2026-12-02.md](AdditionalSpecification-PODecisionRecord-2026-12-02.md) §9）。内容は、一般参加者に公演全体の予算・実績・会計集計を公開しないこと、所属団体の Owner・団体管理者が担当公演でなくても公演会計情報を経費明細まで閲覧できること、およびその API・画面への反映である。本書でいう「D-5 の権限判定機構」は、このうち団体 Owner・団体管理者を判定するために D-5 で整備する共通の判定を指す。H-5（2026-12-02 の判断項目：団体 Owner・団体管理者に公演ごとの会計を見せるか）は D-5 の決定で解消済みであり、独立した実装作業ではない。H-6（一般参加者が自分の登録した経費を閲覧できる現在の動作）は現状維持であり、D-5 の完了条件で動作の維持を確認する。
- 【PO確定、2026-12-04】D-1 は **D-5 全体の完了後に着手する**。D-5 の共通権限判定機構だけが完成しても D-1 には着手しない。D-5 全体の完了は、次のすべてを確認したときとする。
  1. PO決定に基づく閲覧範囲が API に反映されている。
  2. 一般参加者に公演全体の会計集計情報が公開されないようになっている。
  3. 団体 Owner・団体管理者の共通権限判定機構が利用可能である。
  4. 担当外の団体 Owner・団体管理者が必要な会計画面にたどり着ける（§13.1 U-8）。
  5. 画面表示が権限仕様に合っている。
  6. 必要なテストが完了している。
  7. H-6 の既存の動作が維持されている。
  - D-5 の Dev 環境への反映は別途承認事項であり、本設計書によって承認されたものではない。
- 【PO確定】D-5 は現時点で未実装である。（2026-12-03 時点の「D-1 は D-5 の権限判定機構が利用可能になった後に実装する」は、上記 2026-12-04 の決定で置き換えた。）
- 【PO確定】D-1 独自の権限機構は作らない。団体 Owner・団体管理者の判定方式は、D-5 の設計・実装に従う。
- 【事実】`5977d1c` に D-5 の実装はない。リモートのブランチ一覧にも D-5 の実装ブランチはない（2026-12-03、`git ls-remote` で確認）。
- 【事実：既存の団体権限の仕組み】
  - `AuthorizationContract::canForOrganization(requesterId, organizationId, capability)`。`CoreAuthorizationAdapter` が権限ごとに許す団体の役割を決め（L93〜96）、`ProductionAuthorizationService::hasOrganizationRole` で判定する（L85）。
  - 決められている権限は `OrganizationCapability::OWNER`（Owner のみ）と `MEMBER`（Owner・一般メンバー）だけで、団体管理者（ORGANIZATION_MANAGER）を含むものはない。
  - 利用している UseCase：`PostJournalEntryUseCase`、`ListOrganizationProductionResultsUseCase`、`CreateAccountUseCase`、`ListAccountsUseCase`。
  - 公演から所属団体への解決：`ProductionContextContract::getProductionOrganizationId`（`CoreProductionContextAdapter` L73）。
  - 別の判定として `OrganizationAuthorizationService::hasRole(person, organizationId, [RoleKey…])` もある。
- 【設計】§5.1 の「所属団体の OWNER / ORGANIZATION_MANAGER である」の判定は、D-5 が団体管理者を含む判定を上記の既存機構の上に用意した後、それを呼び出す。追加方法（権限と役割の対応の追加か、`hasOrganizationRole` の直接利用か）は D-5 の設計・実装で決まり、D-1 では決めない。

---

## 6. DB設計

### 6.1 追加カラム（`stageart_productions`）

| カラム | 型（案） | NULL | 既定値 | 内容 |
|---|---|---|---|---|
| `accounting_status` | `VARCHAR(20)` | NOT NULL | `'OPEN'` | `OPEN` / `CONFIRMED` |
| `accounting_confirmed_at` | `DATETIME` | NULL | NULL | 決算確定日時 |
| `accounting_confirmed_by` | `CHAR(36)`（既存の PersonId 列に合わせる） | NULL | NULL | 決算確定操作者の PersonId |

- 【事実】既存の `status` は `VARCHAR(20) NOT NULL DEFAULT 'ACTIVE'`、日時列は `DATETIME`（`Installer.php` の `stageart_productions` 定義、L97〜102 付近）。新カラムもこれに合わせる。
- 【設計】`accounting_confirmed_by` の型は、既存の Person 参照列（例：精算記録の実行者列）の定義に合わせて実装時に確定する。
- 【設計】スキーマバージョン：`SchemaUpgrader::CURRENT_VERSION` を `1.49.0` から `1.50.0` に上げる（【事実】現在値は `SchemaUpgrader.php` L62）。アップグレード処理は列追加のみとし、既存行は既定値 `OPEN` になる（§12）。

### 6.2 日時の扱い（既存の UTC 保存方式を維持、P-1）

#### 6.2.1 PO確定事項

【PO確定 P-1】（2026-12-03。第2版の U-3「DB保存段階から JST に統一」を、D-1 については本決定で置き換える）

- D-1 では既存の UTC 保存方式を維持する。
- `accounting_confirmed_at` も、既存の日時保存方式との整合を優先して UTC で保存する。
- API の日時表現・変換は、既存の StageArt 共通仕様に合わせる。
- StageArt 全体の JST 移行は、D-1 とは別の設計課題として扱う（§6.2.4）。
- D-1 の実装に合わせて PHP の既定タイムゾーンを変更しない。既存の日時列の保存方式も変更しない。

#### 6.2.2 既存の保存方式（第2版の確認結果のうち D-1 に関係するもの。追加調査は行っていない）

- 【事実】日時列は `DATETIME`（オフセットなし）で、どのタイムゾーンの時刻かはアプリケーションの書き込み方で決まる。プラグインは `SET time_zone` を発行せず、SQL の日時関数（`NOW()` 等）も使わない。
- 【事実】UTC で保存する方式は2通りある。
  - **明示的に UTC**：書き込み時に `setTimezone(new DateTimeZone('UTC'))` してから `format('Y-m-d H:i:s')`、読み込み時に `new DateTimeImmutable($value, new DateTimeZone('UTC'))`。例：仕訳の `journal_date`（`WordPressJournalEntryRepository.php` L41〜43、L250）、参加者・招待関係の各 Repository。
  - **PHP 既定タイムゾーン（WordPress により UTC）**：タイムゾーンを指定せずに保存・復元する。例：公演の `created_at`・`updated_at`・`published_at`（`WordPressProductionRepository.php` L38, L66, L222〜225）、精算の `last_settled_at`（`WordPressSettlementRepository.php` L35, L97）。
- 【事実】既存仕様 `04-DomainModel/JournalEntry.md` L190 は「DBには既存の他の日時と同じくUTCで保存し…保存時・読込時ともにUTCとして扱う」と定めている。
- 【事実】API は日時を `format(DATE_ATOM)` で出力し、値が持つタイムゾーンのオフセットを付ける（例：`JournalEntryResult.php` L78, L87, L89）。UTC で復元した値は `+00:00` 付きになる。
- 【事実】画面の `parseApiDateTime`（`mobile-rn/src/features/schedule/jst.ts`）は、オフセット付きの値をその時点として読み、JST で整形できる。
- 【事実】会計日付・月次は `AccountingDate` が UTC の時点を Asia/Tokyo に変換して判定している（既存。D-1 では変更しない）。

#### 6.2.3 D-1 で追加する列の扱い

- 【設計】`accounting_confirmed_at` は **明示的に UTC で保存・復元する**（`journal_date` と同じ方式）。
  - 書き込み：`$at->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s')`
  - 読み込み：`new DateTimeImmutable($row['accounting_confirmed_at'], new DateTimeZone('UTC'))`
  - 理由：保存値は同じ行の `created_at`・`updated_at`・`published_at`（PHP 既定＝UTC）と同じ基準になる。そのうえで、PHP 既定タイムゾーンの値に依存しない。PHP 既定タイムゾーンは変更しない。
- 【設計】確定日時は現在時刻（`new DateTimeImmutable()`）から取り、書き込み時に UTC へ1回だけ変換する。
- 【設計】API は既存の共通仕様どおり `format(DATE_ATOM)` で出力する（UTC で復元するため `+00:00` 付き。例：`2026-12-02T15:15:00+00:00`）。
- 【設計】画面は `parseApiDateTime` で読み、JST で表示する（§13.4）。日付の表示は JST の暦日とする（例：上の値は 2026-12-03 00:15 JST）。

#### 6.2.4 StageArt 全体の JST 移行（D-1 の対象外）

- 【PO確定 P-1】StageArt 全体の JST 移行は、将来の独立した設計課題とする。D-1 では、移行の調査・設計・実装、既存データの変換、API・UI への影響調査を開始しない。
- 参考（第2版作成時に確認済みの事項。追加調査はしていない）：
  - 保存方式は「明示的に UTC」「PHP 既定（UTC）」「JST の壁時計時刻（公演回・稽古・タイムテーブル）」の3通りが混在している。
  - PHP 既定タイムゾーンや MySQL の設定を変えるだけでは、既存の値との混在や二重変換が起きるため、移行には列ごとの設計が必要である。
  - これらは将来の課題の入力として残し、D-1 では扱わない。

---

## 7. API設計

### 7.1 決算確定API

`PATCH /wp-json/stageart/v1/productions/{id}/accounting/confirm`

- 【事実】既存の Lifecycle 操作（`/activate`、`/complete`、`/archive`）は PATCH で、`permission_callback` はログイン確認のみ（`require_login`）。権限判定は UseCase で行い、例外を Controller で `WP_Error` に変換する（`ProductionRestController.php` L405〜429）。本APIも同じ方式とする。
- リクエストボディ：なし
- 【設計】成功時は 200。応答は公演の会計決算状態を返す（形式は §7.2）。
- 【設計】UseCase：`ConfirmProductionAccountingUseCase`（Command：productionId、requestedByWordPressUserId）。処理順は以下のとおり。
  1. 操作者の Person を解決
  2. 公演の存在確認
  3. 権限確認
  4. トランザクション開始と Production 行の排他ロック
  5. Lifecycle の確認
  6. 会計決算状態の確認
  7. 精算完了の確認
  8. `confirmAccounting()` の実行と保存

### 7.2 応答への会計決算状態の追加

【設計】以下の3項目を共通の表現として追加する（キー名は案）。

```json
{
  "accounting_status": "OPEN | CONFIRMED",
  "accounting_confirmed_at": "ISO 8601（DATE_ATOM。UTC で復元するため +00:00。例 2026-12-02T15:15:00+00:00）| null",
  "accounting_confirmed_by": "person_id | null"
}
```

| API | 追加方法 |
|---|---|
| `PATCH /productions/{id}/accounting/confirm` | 上記3項目を含む結果を返す（例：`ProductionResult` に3項目を追加して返し、他の Lifecycle 操作と応答形式を揃える） |
| `GET /productions/{id}/accounting`（会計集計） | 【事実】`ProductionAccountingSummaryResult::toArray`（L55〜65）は `production_id`、`has_budget`、`total_budget`、`total_actual` などを返す。ここに3項目を追加する |
| 団体実績一覧（`ListOrganizationProductionResultsUseCase`） | `closing_confirmed` を `accounting_status === CONFIRMED` から導出する（L137 を変更）。独立した判定を持たない。`accounting_status` の併記は実装時に既存応答との整合を見て決める |
| `GET /productions/{id}`（公演） | 画面のボタン制御に必要であれば3項目を追加する。最小限の追加箇所は実装時に確定する |

- 【未確認 U-4】応答の最終形（どの既存 Result に追加するか、`accounting_confirmed_by` を person_id だけ返すか表示名も返すか）は、既存応答・画面の利用箇所と照合して実装時に確定する（PO指示 §3-6「整合性を確認して記述」）。

### 7.3 エラー

| 条件 | HTTP | code（案） |
|---|---|---|
| 未ログイン | 401 | 既存の `require_login` に従う |
| 公演なし | 404 | `stageart_production_not_found`（既存） |
| 権限なし | 403 | `stageart_production_access_denied`（既存） |
| Lifecycle が COMPLETED/CANCELLED 以外 | 409 | `stageart_production_accounting_not_confirmable`（新規） |
| 既に CONFIRMED | 409 | `stageart_production_accounting_already_confirmed`（新規） |
| 精算未完了（不足） | 422 | `stageart_production_settlement_incomplete`（既存を流用） |
| 払い過ぎ（U-1。分割精算後に解消できない場合を含む、U-6） | 422 | `stageart_production_settlement_overpaid`（既存を流用。`total_overpaid_amount`・`members` も同じ形式） |
| CONFIRMED 後の会計変更操作（§8） | 409 | `stageart_production_accounting_confirmed`（新規） |
| ロック待ちタイムアウト・デッドロック | 503 | `stageart_database_busy`（既存の共通処理） |

- 【設計】新規コード名は案であり、実装時に既存の命名（`stageart_production_*`）との重複がないことを確認して確定する。
- 【設計】CONFIRMED 後の拒否は、既存の `stageart_production_closed`（Lifecycle による拒否）とは別コードにする。画面は「公演が終わっている」と「会計が確定している」を区別して表示できるようにする。
- 【事実】既存のエラー形式は `WP_Error(code, message, ['status' => HTTP])` で、各 Controller が UseCase の例外を個別に捕まえて変換している（例：`ProductionRestController::complete` L405〜429）。Controller が捕まえなかった例外は、共通の `RestFailureResponder` が処理する。既存の `ProductionClosedException` は 409（L102）、それ以外は 500 `stageart_internal_error` になる。
- 【設計：変更範囲の限定】共通のエラー処理（`RestFailureResponder`）は変更しない。D-1 で加えるエラーは、対象となる操作の Controller の処理の中だけで変換する。
  - 決算確定 API：§7.3 の表の 404・403・409（2種）・422（2種）を、`ProductionRestController` の確定処理で変換する。
  - CONFIRMED 後の拒否：新しい例外（例：`ProductionAccountingConfirmedException`）を、§8.1 の対象操作の Controller の処理だけで捕まえ、409 `stageart_production_accounting_confirmed` に変換する。対象は、予算の作成・編集・確定、経費の各操作、手入力仕訳の登録、精算・精算取消、Check-in取消、チケットバック／ノルマ設定の更新である。
  - 対象外の操作のエラー応答は変えない。
- 【設計】捕まえ漏れがあると、その操作は 500 になる。§14.3 で、対象操作ごとに 409 になることを REST のテストで確認する。

---

## 8. 決算確定後の操作制限

### 8.1 禁止する操作と実装箇所

| 対象 | 操作 | 実装箇所【事実：UseCase の存在を確認】 |
|---|---|---|
| 予算 | 新規作成 | `Application/Budget/CreateBudgetUseCase` |
| 予算 | 編集 | `Application/Budget/UpdateBudgetUseCase` |
| 予算 | 確定（ACTIVE化） | `Application/Budget/ActivateBudgetUseCase` |
| 経費 | 登録 | `Application/Expense/CreateExpenseUseCase` |
| 経費 | 編集 | `Application/Expense/UpdateExpenseUseCase` |
| 経費 | 申請・取り下げ・再申請 | `Application/Expense/ApplicantExpenseTransitionUseCase`（submit / withdraw / resubmit） |
| 経費 | 承認（自動仕訳を含む） | `Application/Expense/ApproveExpenseUseCase`（【事実】L150 で仕訳を保存） |
| 経費 | 却下 | `Application/Expense/RejectExpenseUseCase` |
| 手入力仕訳 | 登録 | `Application/JournalEntry/PostJournalEntryUseCase`（【事実】L90 で仕訳を保存） |
| チケットバック精算 | 精算 | `Application/Settlement/SettleProductionMemberUseCase`（§9） |
| チケットバック精算 | 精算取消 | `Application/Settlement/CancelProductionMemberSettlementUseCase`（§9） |
| 受付取消 | Check-in取消（返金あり・なし） | `CheckInProcessor::lockForReversal`（§11） |
| チケットバック設定・ノルマ設定 | 変更（CANCELLED 公演を含む。U-10・P-2） | `Application/Ticket/UpdateQuotaAndTicketBackSettingsUseCase`（§8.5） |
| 予約取消 | 仕訳に影響する場合のみ | 【事実】影響しないため新たな制限なし（§11.2） |

- 対象外：`ConfirmExpenseUseCase`（旧形式で、既に全リクエストを `ExpenseOperationRetiredException` で拒否。同クラスのコメント L14〜24）。経費支払い SETTLED（未実装）。
- 閲覧は許可：予算一覧・詳細・費目、経費一覧・詳細、会計集計・明細、仕訳一覧、精算サマリー、団体実績一覧。閲覧権限そのものは D-5 の決定に従う。

### 8.2 自動仕訳の網羅性

- 【事実】仕訳を保存する箇所は次の4つだけである。
  - `CheckInProcessor`（L214〜215：Check-in取消の逆仕訳、L282：受付時のチケット入金）
  - `ApproveExpenseUseCase`（L150）
  - `PostJournalEntryUseCase`（L90）
  - `CreateOrganizationUseCase`（L186：団体作成時。公演会計ではない）
- 【事実】受付時のチケット入金仕訳を作る Check-in は、COMPLETED・CANCELLED（・ARCHIVED）では既に拒否されている（`CLOSED_FOR_ACTIVITY`、`CheckInProcessor::lock`/`lockForCheckIn` L96〜116）。CONFIRMED は COMPLETED/CANCELLED からしか到達しないため、追加の制御は不要である。
- 【設計】残る自動仕訳は「経費承認」と「Check-in取消」で、どちらも §8.1 で拒否する。

### 8.3 判定方式と同時実行

- 【事実】予算・経費・仕訳の各 UseCase は、現在 Production 行をロックしていない（`productions->findByIdForUpdate` / `ProductionActivityLock` の呼び出しなし）。
- 【設計】CONFIRMED の判定をロックなしで行うと、決算確定と同時に実行された会計操作が確定後に保存されうる。このため、各 UseCase は書き込みトランザクションの最初に Production 行を**共有ロック**で読み、`accounting_status` を確認してから書き込む（決算確定は排他ロック）。ロック順序は既存規約（Production → 下位の行）に従う。
- 【設計】共有ロックの取得には、既存の `ProductionActivityLockContract` に会計用のメソッド（例：`lockAccountingOpenProduction`）を追加するか、同等の Application サービスを設ける。どちらにするかは実装時に既存の依存関係に合わせて決める。
#### 8.3.1 UseCase ごとの確認結果と適用（U-5、2026-12-03 確認。§8.3 の方針の具体化であり新しい仕様ではない）

【事実】対象の UseCase はすべて `transactions->run` の中で書き込む（`WordPressTransactionManager` は `START TRANSACTION` を発行する。L68）。

| UseCase | トランザクション【事実】 | 現在のロック【事実】 | D-1 での適用【設計】 |
|---|---|---|---|
| `SettleProductionMemberUseCase` | あり | Production 行・排他（L86）、`SETTLED` 判定（L95） | 同じ位置で CONFIRMED を判定（§9） |
| `CancelProductionMemberSettlementUseCase` | あり | Production 行・排他（L74）、`SETTLED`（L89） | 同上 |
| `UpdateQuotaAndTicketBackSettingsUseCase` | あり（L96〜） | Production 行・排他（L97）、`SETTLED`（L103） | 同上（§8.5） |
| `ReverseCheckInUseCase` | あり（L89） | `lockForReversal` で最初に Production 行・共有（`CheckInProcessor` L139） | ロック直後に判定（§11.1） |
| `CreateBudgetUseCase` | あり（L82〜91） | なし | **Production 行・共有ロックを追加**し、同じトランザクション内で判定 |
| `UpdateBudgetUseCase` | あり（L82〜87） | なし | 同上 |
| `ActivateBudgetUseCase` | あり（L65〜74） | なし | 同上 |
| `CreateExpenseUseCase` | あり（L83〜85） | なし | 同上 |
| `UpdateExpenseUseCase` | あり（L86〜95） | 経費の行・排他（L87） | **Production 行・共有ロックを先に取り**、判定後に経費の行を排他ロック |
| `ApplicantExpenseTransitionUseCase` | あり（L93〜107） | 経費の行・排他（L94） | 同上 |
| `ApproveExpenseUseCase` | あり（L129〜153、仕訳の保存 L150 を含む） | 経費の行・排他（L130） | 同上 |
| `RejectExpenseUseCase` | あり（L69〜82） | 経費の行・排他（L70） | 同上 |
| `PostJournalEntryUseCase` | あり（L88〜90） | なし。公演に属さない団体の仕訳もある（L73〜84） | 公演に属する仕訳（`productionId` あり）だけ、Production 行・共有ロックを追加して判定 |

- 【設計】上の9つ（予算3、経費5、手入力仕訳1）に Production 行の共有ロックを追加し、`accounting_status` の確認は書き込みと同じトランザクション内、ロックの下で行う。決算確定は Production 行の排他ロックを取る。これにより、確定が先に commit した場合は後の会計操作がそれを読んで拒否し、会計操作が先なら確定がその commit を待つ。確定後に会計の書き込みが残ることはない。
- 【設計】経費の行をロックする4つ（Update、ApplicantTransition、Approve、Reject）は、ロック順の規約（Production → 下位の行）に合わせ、次の順にする：(1) 経費の公演 ID をロックせずに読む（公演 ID は変わらない項目）、(2) Production 行を共有ロック、(3) 会計決算状態を判定、(4) 経費の行を排他ロック。経費の行を先にロックする順にはしない（デッドロックの原因になる）。
- 【PO確定：対象外】`UpdateBudgetUseCase`・`ActivateBudgetUseCase` が予算の行をロックしていないことによる同時更新の問題（一方の更新が失われうる）は、D-1 の対象外とする。Production 行の共有ロックではこの問題は解消しない。

### 8.4 決算確定後の訂正

- 【設計】CONFIRMED 後の訂正手段は設けない（調整仕訳は別途仕様化・PO承認後）。将来用の暫定的な迂回機能（管理者による強制解除、状態の直接書き換えAPI等）も設けない。

### 8.5 チケットバック設定・ノルマ設定の変更制限（U-10、P-2）

- 【PO確定 U-10】CONFIRMED 後は、チケットバック設定の変更を禁止する。CANCELLED 公演も対象とする。チケットバック設定は確定額に影響しうるためである。
- 【PO確定 P-2】CONFIRMED 後は、ノルマ設定の変更も禁止する。
  - 既存の更新処理が両方の設定を同時に扱うため、CONFIRMED 後は、どちらか一方だけの変更であっても更新全体を拒否する。
  - CONFIRMED 後は、Lifecycle が COMPLETED か CANCELLED かを問わず、両方の設定の変更を拒否する。
  - OPEN の間は既存の動作を維持する（OPEN かつ CANCELLED も同じ）。
  - 閲覧（GET）は引き続きできる。
  - 新しい設定変更機能や、例外的な変更経路は追加しない。
- 制限はこの2つの設定の変更に限る。公演のその他の情報の変更まで一律に禁止しない。

#### 8.5.1 変更経路の確認結果（読み取りのみ）

| # | 項目 | 結果【事実】 |
|---|---|---|
| 1 | 画面 | `mobile-rn/src/app/(app)/productions/[id]/quota.tsx`（Chapter 32 §4 のチケットバック／ノルマ設定画面）。保存ボタン（`production-ticket-quota-save`、L152）は、保存中（`isPending`）のときだけ無効になる。公演の状態による無効化はない。API 呼び出しは `features/ticket/api.ts` L101〜116（PUT）、`features/ticket/useTickets.ts` L130 |
| 2 | API | `PUT /productions/{id}/quota-ticket-back-settings`（`TicketRestController.php` L123〜134。GET も同じパス）。権限は `Ticket.Manage`（`TicketCapability::MANAGE`） |
| 3 | UseCase | `UpdateQuotaAndTicketBackSettingsUseCase`。**ノルマ設定とチケットバック設定を1回の保存でまとめて更新する。** Production 行を排他ロックで読み直し（L97）、`updateQuota(...)`（L105〜110）と `updateTicketBack(mode, rulesJson)`（L111）を呼んで保存する |
| 4 | Domain | `Production::updateQuota()`（L674）、`Production::updateTicketBack(?string $mode, ?string $rulesJson)`（L696）。現在値は `ticketBackMode()`（L896）、`ticketBackRules()`（L901） |
| 5 | CANCELLED 公演への現在の制御 | `ProductionClosedException::throwIfIn($locked, SETTLED)`（L103）だけで、COMPLETED・ARCHIVED は 409、CANCELLED は変更できる（`ProductionLifecycle.md`「公演活動の制限」の表とも一致） |
| 6 | ほかの変更経路 | `updateTicketBack`・`updateQuota` を呼ぶのはこの UseCase だけ（`plugin/src` を検索）。公演の作成・更新（`CreateProductionUseCase`・`UpdateProductionUseCase`）はチケットバック設定を扱わない |
| 7 | 入力チェックの位置 | チケットバック条件の検証と JSON 化（L90〜93）は、トランザクション（L96〜）の前に行う。不正な入力は `InvalidArgumentException` で、Controller が 422 `stageart_ticket_invalid` に変換する（`TicketRestController::updateQuotaAndTicketBack` L360〜383。403・404・422 をこの処理の中で変換し、`ProductionClosedException` は捕まえずに共通の `RestFailureResponder` が 409 にする）。D-1 の新しい例外は、この処理の中で 409 に変換する（§7.3） |
| 8 | ノルマ設定の会計への影響 | ノルマの不足数・不足額（買い取り額）は、精算サマリー（`GetProductionSettlementSummaryUseCase` L121〜133）に表示される。仕訳と確定チケットバック額には使われていない（§8.2、§4） |

#### 8.5.2 設計

- 【設計】決算確定状態は、`UpdateQuotaAndTicketBackSettingsUseCase` の中で、Production 行の排他ロック（L97）の直後、既存の `SETTLED` 判定（L103）と同じ位置で確認する。ロックの下で読み直した値で判定するので、決算確定（排他ロック）と同時に実行されても、どちらかの結果を後の処理が読む。
- 【設計】CONFIRMED のときは、`PUT /productions/{id}/quota-ticket-back-settings` の更新要求を**内容にかかわらず全体で拒否**し、409 `stageart_production_accounting_confirmed` を返す。何も保存しない。
  - 理由：この API と UseCase が更新するのはノルマ設定（`updateQuota`）とチケットバック設定（`updateTicketBack`）の2つだけで（§8.5.1 の 3）、P-2 により CONFIRMED 後はどちらも変更禁止である。そのため、要求の各項目を現在値と比べる必要がない。
  - 拒否は、要求の入力チェック（チケットバック条件の検証など、ロックの前に行う既存の処理）より後、ロックの下で行う。入力が不正な要求には、既存どおり 422 `stageart_ticket_invalid` を返す。
  - 第2版で予定していた、チケットバック設定の現在値との比較（旧 U-16）は不要になった。
- 【設計】OPEN（CANCELLED を含む）では、既存の動作を変えない。COMPLETED・ARCHIVED は、既存どおり `SETTLED` で 409 `stageart_production_closed` を返す。CONFIRMED の COMPLETED では、先に `SETTLED` の判定（既存の 409 `stageart_production_closed`）が当たる。CONFIRMED の判定はその後に置き、既存の判定順を変えない。
- 【設計】閲覧：`GET /productions/{id}/quota-ticket-back-settings`（`TicketRestController` L123〜128）と、精算サマリーのノルマ不足数・不足額の表示（`GetProductionSettlementSummaryUseCase` L121〜133）は、CONFIRMED 後も変えない。
- 【設計】画面：CONFIRMED のとき、`quota.tsx` のチケットバック設定とノルマ設定の入力欄、および保存ボタン（`production-ticket-quota-save`）を無効化し、「決算確定済みのため変更できません」と表示する。設定値の表示は残す。無効化は表示上の補助で、判定は常にサーバーで行う。
- 【設計】チケットバック設定・ノルマ設定を変える経路は、この API と UseCase だけである（§8.5.1 の 6）。ほかの経路の追加や、CONFIRMED 後の例外的な変更手段は設けない。

---

## 9. 精算取消とLifecycleの関係

| 状況 | 精算 | 精算取消 | 決算確定 |
|---|---|---|---|
| ACTIVE（OPEN） | 可（既存） | 可（既存） | 不可 |
| CANCELLED（OPEN） | 可（既存） | 可（既存） | 精算完了なら可 |
| COMPLETED（OPEN） | **可（変更）** | **可（変更）** | 精算完了なら可 |
| COMPLETED / CANCELLED（CONFIRMED） | **拒否（変更）** | **拒否（変更）** | 不可（既に確定） |
| ARCHIVED（既存データのみ） | 拒否（既存どおり） | 拒否（既存どおり） | 不可 |

- 【設計】ACTIVE→COMPLETED の遷移時の精算完了確認（`CompleteProductionUseCase::guardSettlementComplete`）は現行どおり残す。
- 【設計】COMPLETED 後の精算取消で Lifecycle を ACTIVE に戻さない。「COMPLETED かつ未精算（または払い過ぎ）」の状態を許容し、その間は決算確定を拒否する（§4 #5）。再精算で一致すれば確定できる。
- 【事実】COMPLETED 後は確定チケットバック額を変える操作が引き続き拒否される。
  - 拒否される操作：Check-in取消、予約取消、公演回の編集・中止、チケットバック・ノルマ設定の変更
  - そのため、COMPLETED 後に新しい精算対象は生じない。精算の操作は「取消→再精算」に限られる。
- 【設計：`SETTLED` の変更範囲】`ProductionClosedException::SETTLED` の定数・意味は変更しない。精算・精算取消の2か所だけ、`throwIfIn($locked, SETTLED)` を次の2つに置き換える。
  - 「ARCHIVED なら既存どおり 409 `stageart_production_closed`」
  - 「CONFIRMED なら 409 `stageart_production_accounting_confirmed`」

  対象：`SettleProductionMemberUseCase` L95、`CancelProductionMemberSettlementUseCase` L89。
- 【事実：変更しない `SETTLED` の利用箇所】以下の `SETTLED` 判定は今回変更しない。
  - `UpdateQuotaAndTicketBackSettingsUseCase` L103（`SETTLED` 判定はそのまま残し、その後に CONFIRMED のチケットバック設定・ノルマ設定の変更の判定を追加する。§8.5）
  - `CoreProductionActivityLockAdapter::lockUnsettledProduction`（L31〜34）を経由する箇所
    - Check-in取消（`CheckInProcessor` L139）
    - 予約取消（`CancelReservationUseCase` L82）
    - 公演回の中止（`CancelPerformanceUseCase` L92）
  - `lockUnsettledProductionExclusively`（L36〜39）を経由する公演回の編集（`UpdatePerformanceUseCase` L119）
### 既知の制約（U-6、PO確定）

- 【事実】精算取消は「最後の1回分」だけを戻す操作である（`ProductionLifecycle.md`「決算完了の精算条件」の制約（未解決））。
- 【事実】このため、複数回に分けて精算した後に払い過ぎになると、取消しても一致させられない。
  - 例：300円と300円を精算した後、Check-in の取消で確定額が0円になった場合。最後の300円を取り消しても300円の払い過ぎが残り、それ以上は取り消せない。
  - 精算後の Check-in 取消（返金）は、OPEN の ACTIVE・CANCELLED 公演で起こりうる。
- 【PO確定 U-6】この状態の公演は決算確定を認めない。
  - `accounting_status` は OPEN のまま。確定 API は 422 `stageart_production_settlement_overpaid` で拒否する。
  - 不整合を無視して確定する例外は設けない。
  - 払い過ぎを解消する新機能は、今回作らない。既存の精算機能で解消できないケースは、この既知の制約として残す。
  - 解消手段（精算の減額・返金の記録等）は、`ProductionLifecycle.md`「決算完了後の訂正（設計課題）」と合わせて、別途仕様化が必要である。

---

## 10. ARCHIVED廃止の2段階方針（Q-A）

### 10.1 第1段階（D-1 と同時）：アーカイブ操作の廃止

| 区分 | 廃止対象【事実：所在】 |
|---|---|
| Domain | `Production::archive()`（`Production.php` L491〜498）、遷移 `COMPLETED => [ARCHIVED]`（L457）。COMPLETED の遷移先を `[]` にする |
| Application | `ArchiveProductionUseCase`、`ArchiveProductionCommand`（`UpdateProductionCommand.php` L13 のコメントの参照も整理） |
| API | `PATCH /productions/{id}/archive`：`ProductionRestController` L10〜11（use）、L62・L76・L89（依存）、L172〜（ルート）、L434〜447（`archive()`） |
| DI | `Plugin.php` L110（use）、L637（生成）、L1066（注入） |
| UI | `mobile-rn/src/app/(app)/productions/[id]/index.tsx` L106（`useArchiveProduction`）、L108（`lifecycleBusy` の `archive.isPending`）、L240〜241（アーカイブボタン） |
| UI（API呼び出し） | `mobile-rn/src/features/production/api.ts` L157〜158（`archiveProduction`）、`features/production/useProductions.ts`（`useArchiveProduction`） |
| テスト | アーカイブ操作を検証する PHP テスト：`ProductionTest`、`ProductionLifecycleUseCaseTest` の該当ケース。Jest にアーカイブ操作のテストはない（`mobile-rn/src/app-tests` を検索して該当なし） |

### 10.2 第1段階で一時的に残すもの（既存データの読み込み安全性のため）

- `ProductionStatus::ARCHIVED`（`ProductionStatus.php` L25、L32）：値を消すと、既存の ARCHIVED 行を読み込むときに `fromString` が例外を投げ、その公演を含む一覧・画面が失敗するため。
- ARCHIVED を「終了した公演」として扱う既存の7か所（新規に ARCHIVED を作成・利用する意味ではない）

| # | 箇所 | 扱い |
|---|---|---|
| 1 | `ProductionClosedException::CLOSED_FOR_ACTIVITY`（L24） | 維持 |
| 2 | `ProductionClosedException::SETTLED`（L27） | 維持 |
| 3 | `CreatePerformanceUseCase` L70 | 維持 |
| 4 | `UpdatePerformanceUseCase` L96 | 維持 |
| 5 | `ParticipantInvitationConditions` L26 | 維持 |
| 6 | `ParticipantDisclosurePolicy` L58 | 維持 |
| 7 | `ListProductionsUseCase` L67（一覧からの除外） | 維持 |

- `ListOrganizationProductionResultsUseCase` L137 は D-1 で `accounting_status` 参照に置き換えるため、ARCHIVED の参照はなくなる。既存の ARCHIVED 公演は OPEN（§12）として扱われ、`closing_confirmed = false` になる。
- 画面の状態表示ラベル `ARCHIVED: 'アーカイブ済み'`（`productions/[id]/index.tsx` L45 ほか、公演カード・一覧・公開ページ）は、既存データの表示のために第1段階では残す。
- 精算と精算取消は、ARCHIVED では既存どおり拒否する（§9 の表）。

### 10.3 第2段階（データ確認後、別途承認）

既存の ARCHIVED 公演が存在しない、または別手段で移行済みと確認できた後に、以下を削除する。

- `ProductionStatus::ARCHIVED`、§10.2 の分岐、画面のラベル、関連テスト
- 仕様記述（§15.2 の文書）

前提：

- 既存データの削除・変更・移行は別途PO承認が必要である。
- Dev・本番DBの読み取りは今回承認されていないため、実施していない。

### 10.4 変更しない別ドメインの ARCHIVED

`OrganizationStatus`（D-3 の団体状態）、`ProjectStatus`、`BudgetStatus`（画面側 `features/budget/types.ts`・`form.ts` を含む）、`TicketStatus`（`/tickets/{id}/archive` を含む）、`TimetableStatus`。

---

## 11. 受付取消・予約取消の扱い（Q-B）

### 11.1 受付取消（Check-in取消）

- 【事実】CANCELLED 公演では、返金を伴う Check-in取消が現在許可されている（`CheckInProcessor::lockForReversal` L131〜140、`ProductionLifecycle.md`「公演活動の制限」）。
  - 取消は、チケット入金仕訳とその逆仕訳を保存する（`CheckInProcessor::reverse` L196〜215）。
  - 確定チケットバック額も減らす（確定額は CHECKED_IN の席から計算。`ProductionSettlementCalculator` L32〜36）。
- 【設計】`lockForReversal` の中で、Production 行を共有ロックで取得した後に `accounting_status` を確認し、CONFIRMED なら 409 `stageart_production_accounting_confirmed` で拒否する。CANCELLED / COMPLETED を問わない（COMPLETED は既存の `SETTLED` で既に拒否）。
- 【設計】決算確定前（OPEN）の CANCELLED 公演では、現在の受付取消を維持する。
- 【設計】実装位置：`lockUnsettledProduction` が返す前に会計決算状態を確認する。新しいロックメソッドを追加するか、既存のロック後に別途判定するかは実装時に決める。`SETTLED` の判定（§9）は変えない。

### 11.2 予約取消

【事実】`CancelReservationUseCase` を確認した結果、**予約取消は仕訳に影響しない**。

- 同 UseCase は仕訳 Repository に依存せず、仕訳を保存しない（仕訳を保存する箇所は §8.2 の4か所だけ）。
- 取消できるのは CHECKED_IN 以外の予約で（`Reservation::cancel` L207〜219）、公演回の開始前に限られる（`CancelReservationUseCase` L66〜68）。
- 確定チケットバック額は CHECKED_IN の席だけから計算する。そのため、予約取消は確定額・精算条件にも影響しない（`ProductionSettlementCalculator` L32〜36）。

【設計】PO指示（仕訳に影響しない場合は新たな制限を追加しない）に従い、CONFIRMED を理由とした予約取消の制限は追加しない。既存の Lifecycle による制限は維持する（COMPLETED/ARCHIVED は拒否、CANCELLED は許可）。

#### U-7：NO_SHOW の予約取消（PO確定、2026-12-03：追加対応不要）

【PO確定】下の調査記録にある、NO_SHOW の予約取消によってノルマの集計が変わるケースは、実運用上発生しない。次の方針とする。

- 予約取消を新たに禁止しない。
- ノルマの集計仕様を変更しない。
- D-1 の確定条件にも追加しない。
- 新たな例外処理や機能を追加しない。
- U-7 は設計上の追加対応不要とする。下の調査記録は技術的な経路の記録であり、実運用上の仕様制約として扱わない。

【調査記録（2026-12-03、コードの読み取りによる事実）】

- `Reservation::markNoShow`（L240〜246）は RESERVED のときだけ NO_SHOW にする。`MarkNoShowUseCase`（L58〜86）は公演回の開始を確認しない。NO_SHOW の記録は Production 行の共有ロックの下で CANCELLED・COMPLETED・ARCHIVED を拒否する（`CheckInProcessor::lock` L96〜105）ため、確定後に新たに NO_SHOW になることはない。
- `Reservation::cancel`（L207〜219）は NO_SHOW の取消を禁止していない。`CancelReservationUseCase` は公演回の開始後と、COMPLETED・ARCHIVED を拒否する。CANCELLED では取り消せる。
- ノルマの販売実績は CHECKED_IN と NO_SHOW を数え（`ProductionSettlementCalculator::countedReservationsFor` L80〜97）、精算サマリーのノルマ不足数・不足額（`GetProductionSettlementSummaryUseCase` L121〜133）とメンバー別販売実績（`GetMemberPerformanceSummaryUseCase` L144）に使われる。確定チケットバック額（CHECKED_IN のみ）と仕訳には影響しない。
- 技術的な経路：開演前に NO_SHOW になった予約が残る CANCELLED の Production を確定した後、開演予定時刻より前にその予約が取り消されると、販売実績が1件減る。
- 注記：`MarkNoShowUseCase` のコメント（L23）は NO_SHOW を Ticket Back に数えるように書かれているが、計算の実装（2026-11-10 確定）は Ticket Back に数えない。コメントが古いと判断している（コードは変更しない）。

---

## 12. 既存データ移行方針（Q-C）

- 【設計】スキーマ 1.50.0 のアップグレードで追加する `accounting_status` の既定値を `OPEN` とし、既存の公演はすべて OPEN になる。`accounting_confirmed_at`・`accounting_confirmed_by` は NULL。
- 【設計】既存データ（COMPLETED、ARCHIVED、精算済みであること等）から推測して CONFIRMED にしない。
- 【設計】CONFIRMED にすべき公演は、POが一覧を確認して指定し、指定された公演だけを別手順で確定する。別手順の方法（通常の確定API を権限者が実行する等）と、確定者・確定日時の記録方法は、その時点で別途承認を得る。
- 【影響】移行直後、既存の COMPLETED / ARCHIVED 公演の `closing_confirmed` は true から false に変わる（団体実績一覧の表示が「未確定」になる）。
- 【事実】Dev・本番DBの読み取りは今回承認されておらず、実施していない。対象件数・ARCHIVED の有無は未確認である。

---

## 13. UI設計

### 13.1 会計画面（公演）

| 会計決算状態 | 表示 | 操作 |
|---|---|---|
| OPEN | 「決算未確定」 | 確定ボタンを、権限があり（§5）、Lifecycle が COMPLETED/CANCELLED の場合に表示する。押すと確認ダイアログを出す |
| CONFIRMED | 「決算確定済み」と確定日時（JST） | 確定ボタンなし。予算・経費・精算の変更操作を無効化または非表示にする。閲覧は維持する |

- 【設計】確認ダイアログの文言（案）：「決算を確定します。確定後は予算・経費・精算・受付取消を変更できず、取り消せません。よろしいですか？」
- 【設計】精算が完了していない場合はボタンを無効化して理由を表示するか、押した後に 422 を表示する。どちらにするかは、精算状況を画面が既に持っているか（精算サマリーAPI）を実装時に確認して決める。サーバー側の判定は常に §4 で行う。
- 【設計】CONFIRMED 後に会計変更APIから 409 `stageart_production_accounting_confirmed` が返った場合の表示文言を、エラーメッセージ変換（`mobile-rn/src/utils/errorMessage.ts`）に追加する。
- 【U-8】団体の Owner/管理者が公演の参加者でない場合に、会計画面へたどり着けるか（ナビゲーション・画面の権限フラグ）は D-5 の画面反映に依存する。これは D-5 の完了条件（§5.2 の4）に含まれ、D-1 の着手前に D-5 で確認される。

### 13.2 公演管理画面

- アーカイブボタン（`productions/[id]/index.tsx` L240〜241）を廃止する（§10.1）。

### 13.3 チケットバック／ノルマ設定画面

- CONFIRMED のとき、`productions/[id]/quota.tsx` のチケットバック設定とノルマ設定の入力欄、および保存ボタンを無効化し、理由を表示する。設定値の表示は残す（§8.5.2、P-2）。
- OPEN のとき（CANCELLED を含む）は、既存の画面の動作を変えない。

### 13.4 日時の表示

- 確定日時は、API の値（UTC、`+00:00` 付き）を `parseApiDateTime`（`features/schedule/jst.ts`）で読み、JST で表示する（§6.2.3）。端末のタイムゾーンで変わる `Date#getHours` 等で整形しない。
- これは D-1 で追加する表示に限った扱いで、既存の画面の日時表示は変えない（StageArt 全体の JST 移行は対象外。§6.2.4）。

---

## 14. テスト設計

### 14.1 Domain（PHPUnit）

- OPEN から CONFIRMED に確定でき、確定日時・確定者が設定される
- COMPLETED で確定できる／CANCELLED で確定できる
- PLANNING・ACTIVE・ARCHIVED では確定できない
- CONFIRMED からの再確定は拒否される
- COMPLETED・CANCELLED への Lifecycle 遷移で会計決算状態は変わらない
- `archive()` と COMPLETED→ARCHIVED の遷移がなくなっている
- 既存の ARCHIVED 行は読み込める

### 14.2 Application（PHPUnit）

- 権限：
  - `Settlement.Manage` を持つ PrimaryManager・代理人・会計担当は確定できる
  - 団体の Owner・団体管理者は確定できる
  - 一般参加者・権限のない者は 403
- 精算未完了（不足）で 422 `stageart_production_settlement_incomplete`、払い過ぎで 422 `stageart_production_settlement_overpaid`（U-1）。どちらも `accounting_status` は OPEN のまま
- 分割精算後の払い過ぎ（例：300円＋300円の精算後に確定額0円、最後の1回分を取消しても300円の払い過ぎ）で確定が 422 になり、OPEN のまま（U-6）
- 公演完了の精算判定と決算確定の精算判定が、同じ入力に対して同じ結果になる（共通化後も既存の `SettlementUseCaseTest`・完了のテストが変わらず通る）
- 仮売上・公演仕掛金の状態に関係なく、5条件だけで確定できる（U-9）
- チケットバック設定・ノルマ設定（U-10・P-2）：
  - CONFIRMED の CANCELLED 公演で、チケットバック設定だけを変える要求は 409 `stageart_production_accounting_confirmed`、何も保存されない
  - CONFIRMED の CANCELLED 公演で、ノルマ設定だけを変える要求は 409 `stageart_production_accounting_confirmed`、何も保存されない
  - CONFIRMED の CANCELLED 公演で、両方を変える要求、および現在値と同じ値の要求も 409、何も保存されない
  - CONFIRMED の COMPLETED 公演では、既存の `SETTLED` 判定が先に当たり 409 `stageart_production_closed`（判定順の維持）、何も保存されない
  - CONFIRMED 後も `GET /productions/{id}/quota-ticket-back-settings` と、精算サマリーのノルマ不足数・不足額は取得できる
  - CONFIRMED 後でも、入力が不正な要求は既存どおり 422 `stageart_ticket_invalid`
  - OPEN の CANCELLED 公演では、既存どおり両方の設定を変更できる
  - OPEN の COMPLETED・ARCHIVED は既存どおり 409 `stageart_production_closed`
  - 公演の基本情報など、この2つの設定以外の変更は CONFIRMED 後も既存どおり
- CONFIRMED 後の拒否（409 `stageart_production_accounting_confirmed`）：
  - 予算の作成・編集・確定
  - 経費の登録・編集・申請・取り下げ・再申請・承認・却下
  - 手入力仕訳の登録
  - 精算・精算取消
  - Check-in取消（CANCELLED 公演、返金あり・なし）
- CONFIRMED 後も閲覧系（予算・経費・会計集計・明細・精算サマリー・団体実績一覧）は成功する
- COMPLETED（OPEN）での精算・精算取消は成功し、Lifecycle は COMPLETED のまま
- 精算取消後は確定できず、再精算後に確定できる
- 予約取消：CONFIRMED を理由とした拒否が加わっていない（CANCELLED 公演の予約取消は確定後も既存どおり可、COMPLETED は既存どおり 409 `stageart_production_closed`）
- 既存制約の維持：以下が変わっていない
  - COMPLETED/ARCHIVED での予約取消・Check-in取消・公演回の編集と中止・チケットバック設定の変更の拒否
  - CANCELLED での新規予約・受付の拒否
  - 公演完了時の精算ガード（`SettlementUseCaseTest` の既存ケースのうち「完了後の精算拒否」L529/L552/L572 は、仕様変更に合わせて「CONFIRMED 後の拒否」に書き換える）
- 団体実績一覧：`closing_confirmed` が OPEN で false、CONFIRMED で true。COMPLETED/ARCHIVED であるだけでは true にならない
- 同時実行（可能な範囲）：決算確定と、精算取消・経費承認の競合で、確定後に書き込みが残らない

### 14.3 REST（PHPUnit）

- `PATCH /productions/{id}/accounting/confirm`：200 / 401 / 403 / 404 / 409（`stageart_production_accounting_not_confirmable`・`stageart_production_accounting_already_confirmed`）/ 422
- `/productions/{id}/archive` のルートが登録されていない
- §8.1 の対象操作それぞれで、CONFIRMED 後に 409 `stageart_production_accounting_confirmed` が返る（500 にならない。§7.3 の捕まえ漏れの確認）
- `PUT /productions/{id}/quota-ticket-back-settings`：CONFIRMED（CANCELLED）で 409、OPEN（CANCELLED）で 200
- 対象外の操作のエラー応答が変わっていない（共通のエラー処理を変更していないこと）

### 14.4 移行

- 1.49.0 から 1.50.0 へのアップグレードで、既存の全公演が `accounting_status = OPEN`、`accounting_confirmed_at/by = NULL` になる（ローカルの使い捨て環境で確認する。Dev・本番DBは使わない）

### 14.5 Frontend（Jest）

- OPEN で確定ボタンと確認ダイアログが出る／権限がない・Lifecycle が対象外ならボタンが出ない
- CONFIRMED で「決算確定済み」と表示され、確定ボタンと変更操作が出ない
- 409 `stageart_production_accounting_confirmed` の表示
- 公演管理画面にアーカイブボタンがない
- CONFIRMED でチケットバック設定・ノルマ設定の入力欄と保存ボタンが無効で、設定値は表示される。OPEN（CANCELLED を含む）では既存どおり操作できる
- 確定日時が端末のタイムゾーン（例：UTC・America/Los_Angeles の端末）に関係なく JST で表示される

### 14.6 日時（既存の UTC 保存方式、P-1）

- **DB の保存と取得：** `accounting_confirmed_at` が UTC で保存され、UTC を指定して同じ時点に復元される。PHP 既定タイムゾーンが UTC でも Asia/Tokyo でも、保存値と復元値が変わらない（Repository のテスト。PHP 既定タイムゾーンの設定は変えず、テストの中だけで切り替える）。
- **API との整合：** 確定 API・会計集計 API の `accounting_confirmed_at` が `DATE_ATOM`（`+00:00` 付き）で、DB の保存値と同じ時点を表す。
- **画面との整合：** API の値を、画面が JST の日時として表示する（例：`2026-12-02T15:15:00+00:00` → 2026-12-03 00:15）（Jest）。
- **二重変換がない：** 保存時に UTC へ1回だけ変換し、読み込み時に 9 時間ずれない。画面で JST への変換が1回だけ行われる。
- **日付の境界：** JST の 0 時前後（UTC の 14:59:59 と 15:00:00）に確定したとき、画面に表示される確定日が JST の日付になる（UTC の日付ではない）。
- **既存仕様の維持：** D-1 の変更後も、`AccountingDate` による JST の会計日付・月次の判定（既存のテスト）が変わらない。
- **既存データとの互換：** 1.50.0 へのアップグレード後、既存の日時列の値と、その API 出力が変わらない（D-1 は既存の日時列を変換しない）。

---

## 15. 既存設計との整合性・未確認事項

### 15.1 PO承認事項の反映

| 項目 | 反映箇所 |
|---|---|
| Q-A：ARCHIVED を2段階で廃止 | §10（第1段階で操作を廃止、値と7分岐は残す、第2段階は別途） |
| Q-B：CONFIRMED 後の受付取消を拒否。予約取消は仕訳への影響に応じる | §11（受付取消は拒否。予約取消は仕訳に影響しないことをコードで確認したため制限を追加しない） |
| Q-C：全件 OPEN で移行、CONFIRMED は PO 指定 | §12 |
| U-1：精算完了＝不足なし・払い過ぎなし（既存の完了判定と同じ） | §4（既存の判定を共通化して利用。新しい計算は作らない）、§14.2 |
| U-6：分割精算後の払い過ぎは確定不可、例外なし | §4、§9「既知の制約」、§14.2 |
| U-9：仮売上・公演仕掛金の振替は確定条件に含めない | §2.2、§4、§14.2 |
| U-10：CONFIRMED 後はチケットバック設定の変更を禁止（CANCELLED を含む） | §8.1、§8.5、§13.3、§14.2 |
| P-1：日時は既存の UTC 保存方式を維持。`accounting_confirmed_at` も UTC。API は既存の共通仕様。全体の JST 移行は別課題 | §2.2、§6.2、§7.2、§13.4、§14.6 |
| P-2：CONFIRMED 後はノルマ設定も変更禁止。どちらか一方の変更でも更新全体を拒否 | §2、§8.1、§8.5、§13.3、§14.2、§14.3、§14.5 |
| （U-3：DB保存から JST に統一） | 第2版で反映したが、D-1 については P-1 で置き換えた。StageArt 全体の JST 化は将来の独立した設計課題（§6.2.4） |
| U-5：9つの会計更新 UseCase に Production 行の共有ロックを追加、判定は同一トランザクション内、確定は排他ロック、経費4つは Production 行→経費行の順、予算行のロック不足は対象外 | §8.3.1 |
| U-7：NO_SHOW の予約取消によるノルマ集計の変動は実運用上発生しないため追加対応不要 | §11.2「U-7」 |
| D-5：未実装。D-1 は D-5 全体の完了後に着手（2026-12-04。2026-12-03 時点の「権限判定機構の利用可能後」を置き換え）。D-1 独自の権限機構は作らない | §5.2、§13.1、§15.3、付録 |
| 旧 D-1 ブランチ `docs/d1-accounting-close-design` は旧設計（マージしない、削除しない、取り込まない） | §15.4 |

### 15.2 既存文書との矛盾と整合性更新（2026-12-03）

2026-12-03 の文書整備指示により、下表の5文書のうち4文書を調査用 worktree 上で更新した（commit・push はしていない）。ロードマップは、正本（`docs/roadmap-centralized-20261202` @ `eda81b4`）が別ブランチにあり、調査用 worktree の未追跡版は保護対象のため、更新案を作業用ファイルとして作成した（worktree の外）。各文書では、現行実装（D-1 の実装前）の記述を「現行」と明記して残し、D-1 の確定仕様（実装は未承認）を注記・追記した。

| 文書 | 2026-12-03 の対応 |
|---|---|
| `04-DomainModel/ProductionLifecycle.md` | 1.3。COMPLETED を公演完了とし、「会計決算状態（D-1）」節、CONFIRMED 後の制限表、D-1 の実装後の変更点、ロック規約、Archive Rule の2段階廃止、Business Rules を更新 |
| `04-DomainModel/AccountingUIAndReportingPolicy.md` | 1.6。Production Closing・Authority・Lock と要約の箇条書きに D-1 の注記（確定条件、権限、D-5 依存、ロックの開始、振替を条件に含めない） |
| `08-API/ProductionAPI.md` | 4.3。「Confirm Production Accounting（会計決算確定。D-1）」節を追加。Archive Production を廃止と明記。ロック・精算の表・用語を注記 |
| `04-DomainModel/PublicationStateModel.md` | ARCHIVED の行に、Lifecycle の ARCHIVED 廃止と、表示区分としての扱いは第2段階で決める旨を注記 |
| ロードマップ（正本 `eda81b4`） | 更新案を作業用ファイルとして作成（§2・§4.3・Phase 2・変更履歴）。正本ブランチへの反映は別途承認が必要 |

【記録：追加の整合（2026-12-03）】その後の指示により、§15.4 に挙げた旧ブランチの変更文書のうち、次の9文書を調査用 worktree 上で更新した（commit・push はしていない）。いずれも既存の記述は「現行」として残し、D-1 の確定仕様（実装は未承認、D-5 の実装後に実装）を注記・追記した。新しい権限・役割・仕様は加えていない。

| 文書 | 2026-12-03 の対応 |
|---|---|
| `04-DomainModel/ExpenseApprovalWorkflow.md` | 「Production決算の確定」は公演完了を指し会計決算確定とは別である旨を注記。「会計決算確定（CONFIRMED）後の経費操作（D-1）」節を追加（拒否する操作、閲覧可、ロック順、旧形式の CONFIRMED との区別） |
| `09-Authorization/ProductionDelegatePolicy.md` | 会計決算確定の権限者（既存の `Settlement.Manage` と、D-5 による団体 Owner・団体管理者）、アーカイブの廃止（2段階）、会計決算確定は Lifecycle の遷移ではない旨を注記 |
| `04-DomainModel/CheckIn.md` | 「公演状態による制限」に、CONFIRMED 後の Check-in取消の拒否（CANCELLED を含む）と判定の優先順位を注記。予約取消には制限を加えない |
| `08-API/ReservationAPI.md` | 「公演状態による制限」に、CONFIRMED 後の Check-in取消の拒否と判定の優先順位を注記。セルフサービスの予約取消の仕様は変えない |
| `08-API/README.md` | 共通エラーの節に、D-1 のエラーは共通処理に加えず対象の Controller で変換する旨、コード名（案）と参照先を注記 |
| `04-DomainModel/AccountingPolicy.md` | 確定条件（未収金・未払金の確認を含めない。U-9）、会計決算状態、確定後の制限、振替を確定処理に含めない旨、確定後の訂正を注記 |
| `04-DomainModel/AccountingConsistencyPolicy.md` | 「会計決算確定（D-1）との整合」を追加（状態、確定条件、確定後の制限、トランザクションとロック、確定後の訂正） |
| `OrganizationAccountingAndProductionCostPolicy.md` | 仮売上・公演仕掛金の振替は確定条件・確定処理に含めない旨と、公演別実績の決算状態の表示を補足 |
| `29-ProductionSettlementScreen.md` | §7.3 を追加（用語、OPEN の間の精算、確定条件、CONFIRMED 後の操作制限、閲覧できる範囲） |

【記録：最終整合レビュー後の修正（2026-12-03）】

- `04-DomainModel/ProductionLifecycle.md`「会計決算確定（CONFIRMED）後の制限（D-1）」：COMPLETED かつ CONFIRMED の判定順の記述から「精算」を除いた。精算・精算取消は §9 に従い CONFIRMED による拒否（409 `stageart_production_accounting_confirmed`）を優先し、チケットバック／ノルマ設定の変更は §8.5.2 に従い既存の 409 `stageart_production_closed` が先に当たる。
- Check-in取消の判定の優先順位（§11.1）を `ProductionLifecycle.md`・`CheckIn.md`・`08-API/ReservationAPI.md` で統一した：COMPLETED かつ CONFIRMED は既存の判定が先に当たり 409 `stageart_production_closed`、CANCELLED かつ CONFIRMED は 409 `stageart_production_accounting_confirmed`。
- 手入力仕訳の共有ロックの対象を、`productionId` を持つ（公演に属する）仕訳に限ることを `ProductionLifecycle.md`・`08-API/ProductionAPI.md` に明記した（§8.3.1）。
- `08-API/ProductionAPI.md` の決算確定 API の Errors 表に、401（未ログイン）と 503 `stageart_database_busy` は既存の共通エラーとして `08-API/README.md` を参照する旨を明記した。エラーコード名は引き続き案とする（U-12）。

更新前の矛盾の一覧（第3版までの記録）：

| 文書 | 矛盾する記述 | 本設計 |
|---|---|---|
| `04-DomainModel/ProductionLifecycle.md` | 「COMPLETED＝決算完了」「COMPLETEDは精算が締まった状態」（Completion Rule、Business Rules）。「公演活動の制限」表の、COMPLETED でのメンバー精算・精算取消の拒否。「Archive Rule」と基本遷移の「COMPLETED → ARCHIVED」。「CANCELLEDは決算完了できない…締める操作がない」 | 会計決算は独立状態。COMPLETED（OPEN）での精算・精算取消は可。アーカイブ操作は廃止。CANCELLED も決算確定できる |
| `04-DomainModel/ProductionLifecycle.md`「公演活動の制限」 | CANCELLED でチケットバック・ノルマ設定の変更は「可」 | CONFIRMED 後は両方の設定の変更を拒否する（U-10・P-2）。OPEN の CANCELLED は既存どおり可 |
| `04-DomainModel/AccountingUIAndReportingPolicy.md` | 「独立した『会計完了』の状態は設けない」（L187）。「Production決算の確定（公演の完了、ACTIVE → COMPLETED）を実行できるのは、Primary Managerのみ」（L177、L300）。「決算確定後は公演会計を完全ロック」「決算後の修正は…Organization Accounting側の調整仕訳で行う」（L193〜197、L301〜302） | 独立した会計決算状態を新設する。決算確定は §5 の権限者が行う。決算後の訂正手段は今回設けない（調整仕訳は別途仕様化） |
| `04-DomainModel/AccountingUIAndReportingPolicy.md` | 「Production決算は未収金・未払金がすべて解消され、仮売上・公演仕掛金の決算処理を行ったうえで確定可能」（L298。L144 付近にも仮売上・公演仕掛金の確認の記述） | 本設計の確定条件は §4 の5条件のみ。仮売上・仕掛金の振替等は扱わない（U-9） |
| `08-API/ProductionAPI.md` | 「Archive Production」（L393〜409）。「精算と公演状態」表（COMPLETED / ARCHIVED で精算・チケットバック設定変更 409）。排他ロック対象に `/archive`（L700 付近）。L131 のアーカイブ権限の記述 | アーカイブAPIを廃止する。精算の拒否条件を CONFIRMED に変更する。CONFIRMED 後のチケットバック・ノルマ設定変更の拒否を追加する。確定APIを追加する |
| `04-DomainModel/PublicationStateModel.md` | ARCHIVED を「Production Lifecycle終了後も記録として公開維持」する状態として記載（L72〜77） | アーカイブ操作を廃止する（第2段階で記述を整理） |
| `docs/StageArtDevelopmentRoadmap.md`（調査用作業ツリーの未追跡版。正本は `docs/roadmap-centralized-20261202` ブランチ） | D-1 を「公演完了後の会計ロック」と記載（L89、L135、L202） | 本設計で D-1 を「会計決算確定」として具体化した。ロードマップの更新は今回行わない |

- 【記録】第3版までは「これらの文書の改訂は D-1 の実装承認後に行う」としていたが、2026-12-03 の文書整備指示により、上記のとおり設計確定の範囲で先に整備した。D-1 の実装時は、実装結果に合わせて「現行」の記述を置き換える。
- 【事実】日時については、P-1 により D-1 は既存の UTC 保存方式（`04-DomainModel/JournalEntry.md` L190、`PublicSiteGenerationPolicy.md` L256・L415、`ProductionCreationWizardConsistencyPolicy.md` L131、`AccountingDate` のコメント）に従う。第2版で挙げたこれらの文書との食い違いは、D-1 についてはなくなった。StageArt 全体の JST 移行で、これらの文書をどう扱うかは、将来の設計課題で検討する（§6.2.4）。

### 15.3 未確認事項・判断が必要な事項

#### 解決済み（PO確定）

| ID | 内容 | 結論 |
|---|---|---|
| U-1 | 精算完了に払い過ぎなしを含めるか | 含める。既存の完了判定と同じ（§4） |
| U-3 | 日時の基準 | 第2版で「DB 保存から JST」としたが、D-1 については P-1 で置き換え |
| U-6 | 分割精算後の払い過ぎ | 確定不可、OPEN のまま、例外なし、新機能なし（§9） |
| U-9 | 仮売上・公演仕掛金の振替 | 確定条件に含めない（§4） |
| U-10 | CONFIRMED 後のチケットバック設定変更 | 禁止（CANCELLED を含む）。OPEN の CANCELLED は既存どおり（§8.5） |
| P-1 | D-1 の日時保存方式 | 既存の UTC 保存方式を維持。`accounting_confirmed_at` も UTC。API は既存の共通仕様。全体の JST 移行は別課題（§6.2） |
| P-2 | CONFIRMED 後のノルマ設定変更 | 禁止。どちらか一方の変更でも更新全体を拒否。OPEN（CANCELLED を含む）は既存どおり。閲覧は可（§8.5） |
| （旧 U-16） | `ticketBackRules` の現在値との比較 | P-2 により CONFIRMED 後は更新全体を拒否するため、比較は不要になった（§8.5.2） |
| U-5 | 会計更新 UseCase のトランザクション境界とロック | 全 UseCase がトランザクション内で書き込むことを確認。9つに Production 行の共有ロックを追加（§8.3.1） |
| U-7 | NO_SHOW の予約取消とノルマ集計 | 実運用上発生しないため追加対応不要（§11.2） |
| U-2 | 団体 Owner／管理者の判定方式 | D-5 の設計・実装に従う。D-1 は D-5 全体の完了後に着手（§5.2） |
| （D-5 依存） | D-1 の着手条件（D-5 の権限判定機構までか、D-5 全体か） | D-5 全体の完了後に着手（2026-12-04 PO決定、§5.2） |

#### PO判断が必要な事項

- なし（2026-12-04 時点）。D-1 の着手条件は 2026-12-04 に PO が決定した（上の「解決済み」の表）。

#### 追加調査が必要な事項（実装時またはデータ確認時）

| ID | 内容 | 時期 |
|---|---|---|
| U-4 | 応答への3項目の追加先と最終形（§7.2） | 実装時 |
| U-8 | 団体 Owner/管理者が会計画面へ到達できるか（D-5 の画面反映に依存） | D-5 の完了条件として D-5 で確認する（D-1 着手前。§5.2） |
| U-11 | 既存の ARCHIVED 公演の有無と件数、CONFIRMED にすべき公演の一覧 | DB 読み取りの別途承認後 |
| U-12 | 新規エラーコード名（§7.3）の最終確定 | 実装時 |

#### 将来の独立した設計課題（D-1 の対象外。P-1）

- StageArt 全体の JST 移行。第2版の U-13（Dev・本番の PHP／MySQL のタイムゾーン設定）、U-14（既存日時データの実際の保存基準）、U-15（端末のタイムゾーンに依存しうる画面の日時表示）は、この課題の入力として残す。D-1 では調査しない。

### 15.4 旧 D-1 設計ブランチの扱い（PO確定、2026-12-03）

- 【事実】`docs/d1-accounting-close-design`（`1bd48fbc244656e035a22274afc88793893e2a2a`、2026-11-25、未マージ）は、17文書を変更した旧 D-1 設計である。旧設計は、決算確定を公演完了の**前**（ACTIVE・CANCELLED）に行い、既存の COMPLETED・ARCHIVED を確定済みとして扱い、確定後の拒否に `stageart_production_closed` を使い、未収金・未払金や仮売上・仕掛金を確定の前提に含めていた。
- 【PO確定】このブランチは、現行の D-1 v3（本書）に置き換えられた旧設計として扱う。
  - マージ対象にしない。
  - ブランチは削除しない。
  - 旧設計の記載を現行仕様に取り込まない。
- 旧ブランチで変更されていた文書のうち、§15.2 の5文書以外（`AccountingPolicy.md`、`AccountingConsistencyPolicy.md`、`Budget.md`、`CheckIn.md`、`ExpenseApprovalWorkflow.md`、`JournalEntry.md`、`Reservation.md`、`08-API/PerformanceAPI.md`、`08-API/README.md`、`08-API/ReservationAPI.md`、`09-Authorization/ProductionDelegatePolicy.md`、`29-ProductionSettlementScreen.md`、`OrganizationAccountingAndProductionCostPolicy.md`、`modules/Accounting.md`）は、本線（`5977d1c`）の記述と D-1 v3 の矛盾の有無を別途確認することとし、当初の整備（§15.2 の5文書）では変更しなかった。
- 【記録：確認結果（2026-12-03）】上記14文書の確認と対応は次のとおり。いずれも旧ブランチの記載は取り込まず、本線の記述に D-1 v3 の注記を加えた。
  - 更新済み（9文書。内容は §15.2 の「追加の整合」）：`AccountingPolicy.md`、`AccountingConsistencyPolicy.md`、`CheckIn.md`、`ExpenseApprovalWorkflow.md`、`08-API/README.md`、`08-API/ReservationAPI.md`、`09-Authorization/ProductionDelegatePolicy.md`、`29-ProductionSettlementScreen.md`、`OrganizationAccountingAndProductionCostPolicy.md`
  - 変更不要（5文書）：`Budget.md`（ARCHIVED は予算の状態で、公演の ARCHIVED とは別）、`JournalEntry.md`（該当する記述なし）、`Reservation.md`・`08-API/PerformanceAPI.md`（予約・公演回の制限は D-1 で変わらない）、`modules/Accounting.md`（該当する記述なし）

---

## 付録：実装順と依存

1. D-5（会計情報の閲覧権限整備）全体の完了が先に必要。D-5 は現時点で未実装であり、D-1 は D-5 全体の完了（§5.2 の完了確認項目1〜7）を確認した後に着手する（2026-12-04 PO決定）。D-1 は D-5 で整備した共通の権限判定機構を使う。
2. D-1 の実装単位（案）：
   1. Domain・DB（会計決算状態、1.50.0、アーカイブ操作の廃止）
   2. 決算確定 UseCase・API
   3. 会計操作のロック（§8）・精算（§9）・受付取消（§11）
   4. `closing_confirmed`
   5. 画面
   6. 文書の改訂（§15.2）
3. 各単位のテストを同じ単位で追加・更新する。
