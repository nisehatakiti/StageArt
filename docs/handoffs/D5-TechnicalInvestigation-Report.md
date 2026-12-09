# D-5 段階0 技術調査報告書（実装前確認）

- 対象：D-5「会計情報の閲覧権限整備」第16版（`docs/handoffs/D5-AccountingInformationAccess-Design.md`）と D-5 専用ロードマップ（`docs/handoffs/D5-AccountingInformationAccess-Roadmap.md`）の段階0
- 調査日：2026-12-09
- 調査対象ブランチ：`docs/d5-accounting-information-access-v16`（HEAD `3b9ca31e348584fe8e7405790c6c4a82d764f204`）
- 位置付け：**現状調査の報告であり、実装の承認ではない。** 本書は設計書・PO 決定を変更しない。PO 決定④〜⑦と D-1 との責任分界は第16版のまま扱う。

凡例

| 印 | 意味 |
|---|---|
| 【PO決定】 | 設計書第16版に記録済みの PO 決定（本書では引用だけ） |
| 【事実】 | 対象ブランチのコードで確認した事実（ファイル・行番号は HEAD `3b9ca31` のもの） |
| 【調査結果】 | 事実から導いた整理・影響の分析 |
| 【提案】 | 技術的な選択肢・推奨。**PO 決定ではない。** 実装着手時に PO 承認を得る |
| 【未確認】 | 今回の調査で確認できなかった事項。推測で補っていない |

---

## 0. 調査対象と調査範囲

### 0.1 調査した版

- 【事実】対象ブランチの HEAD は `3b9ca31`。`git diff 5977d1c 3b9ca31 -- plugin mobile-rn` は空で、アプリケーションコードは設計書第16版が【事実】の基準にした `5977d1c` と同一である（`5977d1c` 以降のコミットは文書だけ）。
- 【事実】`main`（`554a018`）にあって対象ブランチにないコミットの差分（merge-base 比較）は `docs/StageArtDevelopmentRoadmap.md` だけで、`plugin/`・`mobile-rn/` のコードに差はない。
- 【事実】作業は scratchpad の独立したクローン（HEAD `3b9ca31`、作業ツリーの変更なし）で、ファイルの読み取りだけで行った。

### 0.2 調査範囲外

- DB の実データ、Dev・本番環境（接続していない）。
- 元の作業ツリー（`C:\Users\hatah\Documents\StageArt`、ブランチ `feature/user-account-identity`）にある未コミットの変更（`mobile-rn` の団体画面・メニュー、`docs/04-DomainModel` など）。GitHub 上の対象ブランチに含まれないため調査対象外とした。実装着手時に、この未コミットの変更と D-5 の変更が重ならないかの確認が必要である（§9 の前提条件 6）。
- テストの実行（禁止事項のため実行していない。テストは存在と内容の確認だけ）。

### 0.3 調査した主なファイル

| 区分 | ファイル |
|---|---|
| 役割・団体の権限 | `plugin/src/Domain/Role/RoleKey.php`、`RolePermissions.php`、`plugin/src/Domain/Membership/Membership.php`、`MembershipRepositoryInterface.php`、`plugin/src/Application/Organization/OrganizationAuthorizationService.php`、`AssignOrganizationDelegateUseCase.php`、`RevokeOrganizationDelegateUseCase.php`、`OwnerTransferUseCase.php`、`ListOrganizationsUseCase.php`、`GetOrganizationUseCase.php`、`OrganizationResult.php`、`OrganizationMemberResult.php` |
| Core の契約 | `plugin/src/Core/Contract/AuthorizationContract.php`、`OrganizationCapability.php`、`OrganizationContextContract.php`、`ProductionContextContract.php`、`ProductionSummary.php`、`MembershipContract.php`、`plugin/src/Core/Adapter/CoreAuthorizationAdapter.php`、`CoreOrganizationContextAdapter.php` |
| 公演の権限 | `plugin/src/Application/Production/ProductionAuthorizationService.php`、`ProductionResult.php`、`plugin/src/Application/ProductionDelegate/CreateProductionDelegateUseCase.php` |
| 会計 API | `plugin/src/Application/OrganizationAccounting/*`、`ProductionAccounting/*`、`Budget/ListBudgetsUseCase.php`、`Expense/ListExpensesUseCase.php`、`JournalEntry/ListJournalEntriesUseCase.php`、`Settlement/GetProductionSettlementSummaryUseCase.php`、`plugin/src/Presentation/Rest/AccountRestController.php`、`OrganizationRestController.php` |
| Lifecycle | `plugin/src/Domain/Production/Production.php`、`plugin/src/Application/Production/CompleteProductionUseCase.php`、`ArchiveProductionUseCase.php`、`plugin/src/Presentation/Rest/ProductionRestController.php`、`plugin/src/Infrastructure/WordPress/Persistence/WordPressProductionRepository.php` |
| DB 定義 | `plugin/src/Infrastructure/WordPress/Schema/Installer.php`、`SchemaUpgrader.php` |
| Seeder | `plugin/scripts/seed_web_beta.php`、`seed_web_beta_cleanup.php`、`docs/testing/SeedData.md` |
| 画面 | `mobile-rn/src/components/chrome/useNavMenu.ts`、`mobile-rn/src/app/(app)/organizations/[id]/members.tsx`、`mobile-rn/src/features/organization/api.ts`・`useOrganizations.ts`、`mobile-rn/src/types/api.ts` |
| テスト | `plugin/tests/Core/ModuleDependencyDirectionTest.php`、`plugin/tests/Application/Organization/*`、`OrganizationAccounting/*`、`ProductionAccounting/*`、`Production/ProductionLifecycleUseCaseTest.php`、`mobile-rn/src/app-tests/useNavMenu.test.tsx` ほか（§1〜§7 に記載） |
| 設計書 | D-5 設計書第16版、D-5 専用ロードマップ、D-1 設計書（`docs/handoffs/D1-AccountingClosingConfirmation-Design.md`）§10 |

---

## 1. Membership・Role と団体会計担当者の接続方法（設計書 §11.3 の 1・4）

### 1.1 現状

- 【事実】団体の役割は Membership 1 件につき 1 つ（`Membership::$roleKey`、`plugin/src/Domain/Membership/Membership.php`）。変更は `Membership::changeRole(RoleKey)` だけ。状態は `REQUESTED`・`ACTIVE`・`REJECTED`。
- 【事実】役割の値は `RoleKey`（`plugin/src/Domain/Role/RoleKey.php`）の 11 種類で、団体と公演の両方で同じ型を使う（同ファイルの注記：「RoleAssignmentという独立Domainは作成しない」）。団体で使っているのは `OWNER`・`MEMBER`・`ORGANIZATION_MANAGER`。
- 【事実】団体管理者（代理人）は、別テーブルではなく `ORGANIZATION_MANAGER` への `changeRole` で表している（`RoleKey.php` L41〜54 の注記、`AssignOrganizationDelegateUseCase.php` L59）。注記は `docs/04-DomainModel/Organization.md` の「一つのMembershipへ複数Roleを直接付与する構造は基本設計としない」を引用している。
- 【事実】DB：`stageart_memberships.role_key` は `VARCHAR(20) NOT NULL`（`Installer.php` L186〜198）。`ORGANIZATION_MANAGER` はちょうど 20 文字である。`(organization_id, person_id)` の UNIQUE 制約はなく、KEY は `organization_id`・`person_id` それぞれ。
- 【事実】スキーマの現在のバージョンは `1.49.0`（`SchemaUpgrader.php` L62 `CURRENT_VERSION`）。
- 【事実】団体の役割の判定は `OrganizationAuthorizationService::roleFor()`・`hasRole(Person, OrganizationId, string[])`（L37〜55）。ACTIVE の Membership の `roleKey` が許可リストに含まれるかを見る。
- 【事実】Core の契約側：`CoreAuthorizationAdapter::roleKeysGranting()`（L91〜98）は `OrganizationCapability::OWNER => [OWNER]`、`OrganizationCapability::MEMBER => [OWNER, MEMBER]` の 2 つだけを持つ。**`ORGANIZATION_MANAGER` はどちらにも含まれない。**
- 【事実】`OrganizationCapability::MEMBER` を使っているのは `ListAccountsUseCase`（L66。団体の勘定科目一覧）。`OWNER` は `CreateAccountUseCase`（L65）、`PostJournalEntryUseCase`（L84）、`ListOrganizationProductionResultsUseCase`（L84）。
- 【事実】Membership の `roleKey` を読んでいる箇所（`hasRole` 以外）：`MyMembershipResult`、`OrganizationMemberResult`、`ListOrganizationsUseCase` L64・`ListProjectsUseCase` L64（`current_person_role` の値）、`GetOrganizationUseCase` L42、`GetProjectUseCase` L44、`UpdateOrganizationUseCase` L40〜42、`UpdateOrganizationLogoUseCase` L39〜41、`OwnerTransferUseCase` L77、`AssignOrganizationDelegateUseCase` L55、`RevokeOrganizationDelegateUseCase` L46、`WordPressMembershipRepository` L37。

### 1.2 D-5 v16 との整合性

- 【PO決定】団体会計担当者は団体単位の新しい役割（④）で、閲覧権限だけを持つ。役割の新設は、団体会計担当者に限る個別の例外（⑥）。
- 【調査結果】既存の「1 Membership・1 役割」の構造と、団体の役割を `RoleKey` の値で表す方式（団体管理者の前例）は、④・⑥と矛盾しない。どちらの方式を取るかは設計書 §11.3 の 1・4 のとおり未決である。

### 1.3 技術的な選択肢（【提案】。PO 決定ではない）

| 案 | 内容 | 影響 |
|---|---|---|
| A | `RoleKey` に団体会計担当者の値を 1 つ加え、Membership の `role_key` に `changeRole` で設定する（団体管理者と同じ方式） | 既存の前例・`Organization.md` の「1 Membership に複数の役割を付けない」と一致する。新しいテーブルは不要。ただし次の a〜d への対応が必要 |
| B | Membership とは別に、団体会計担当者の割当を記録するテーブル（または `stageart_memberships` の列）を設ける | 団体管理者と兼任でき、代理人の解除・Owner 交代の影響を受けない。一方、新しいテーブル・列（スキーマ変更）と Repository が必要になる。`RoleKey.php` の「RoleAssignmentという独立Domainは作成しない」、`Organization.md` の「1 Membership に複数の役割を付けない」との整合を別途判断する必要がある |

案 A を採る場合に対応が必要な点（【調査結果】）

- a. **列の長さ**：`role_key` は `VARCHAR(20)`。値の名前を 20 文字以内にする（例：`ORGANIZATION_ACCOUNTANT` は 23 文字で入らない）か、列を広げる（スキーマ変更）。20 文字を超える値を保存すると、MySQL の strict モードではエラー、非 strict モードでは切り詰めになる。【未確認】本番・Dev の `sql_mode`。
- b. **兼任できない**：1 Membership・1 役割のため、団体管理者・Owner は同時に団体会計担当者になれない。閲覧範囲は団体管理者・Owner の方が広いため閲覧への影響はない。ただし次の場面の扱いを決める必要がある（§8 の PO 判断候補 1）。
  - 団体会計担当者を団体管理者に割り当てると、`role_key` が `ORGANIZATION_MANAGER` に上書きされる。その後に団体管理者を解除すると `RevokeOrganizationDelegateUseCase` L50 が `MEMBER` に戻すため、団体会計担当者には戻らない。
  - Owner 交代（`OwnerTransferUseCase` L113）で、旧 Owner は `MEMBER` になる。
- c. **権限の縮小が起こりうる箇所**：`OrganizationCapability::MEMBER` は `[OWNER, MEMBER]` だけを許すため、`MEMBER` の人を団体会計担当者に変えると、`GET /organizations/{id}/accounts`（`ListAccountsUseCase`）が拒否されるようになる。PO の禁止事項「権限範囲の縮小」に当たるおそれがあるため、案 A を採るなら `roleKeysGranting` の `MEMBER` に新しい値を加えることが前提になる。【調査結果】`ORGANIZATION_MANAGER` も現在 `MEMBER` に含まれていない（既存の状態。D-5 では変えない。§8 の確認候補 4）。
- d. **公演の担当の役割として割り当てられないこと**：`RoleKey` は団体と公演で共通である。`CreateProductionDelegateUseCase`（L76〜82）は `RoleKey::fromString` の後、公演管理者なら任意の役割を割り当てられる（`canManageProductionDelegateRole` L443〜447）。今回の調査では、団体の役割（`OWNER` など）を公演の担当として割り当てることを禁じる処理を確認できなかった【未確認：REST 層の引数の検証を含む全経路】。新しい値に `RolePermissions::MAP` の権限を与えなければ公演の権限は生じないが、公演の担当として割り当てられないようにするかは確認が必要である。

- 【提案】案 A を推奨する。理由：既存の団体管理者と同じ方式で、既存文書の「1 Membership に複数の役割を付けない」「独立した RoleAssignment を作らない」と整合し、判定（`hasRole`・`roleKeysGranting`）にそのまま載る。前提として上の a・c の対応と、b の扱いの決定が必要である。
- スキーマ変更の要否（§11.3 の 4）：案 A で 20 文字以内の値を使えば、団体会計担当者のための DB 変更は不要。案 B、または 20 文字を超える値を使う場合は必要。

---

## 2. 団体会計担当者の割当・解除に関係する既存 API・画面・DB（§11.3 の 2）

### 2.1 現状

- 【事実】既存の団体管理者の割当・解除
  - API：`POST /organizations/{id}/delegates`（本文 `person_id`）、`DELETE /organizations/{id}/delegates/{personId}`（`OrganizationRestController.php` L199〜218）。
  - UseCase：`AssignOrganizationDelegateUseCase`（Owner だけ。L44。対象は ACTIVE の Membership で、Owner でないこと。L52〜57）、`RevokeOrganizationDelegateUseCase`（Owner だけ。L35。対象が `ORGANIZATION_MANAGER` であること。L46）。
  - テスト：`plugin/tests/Application/Organization/OrganizationDelegateUseCaseTest.php`、Jest：`web-organization-members-delegate*.test.tsx`（4 件）。
- 【事実】画面：メンバー管理画面 `mobile-rn/src/app/(app)/organizations/[id]/members.tsx`
  - 閲覧・管理できるのは `current_person_role` が `OWNER` か `ORGANIZATION_MANAGER`（L22〜24 の `canManage`）。
  - 表に「代理人」のチェックボックスがあり、操作は Owner だけ（L105〜117 `handleToggleDelegate`、L158〜163）。役割の表示は `roleLabel()`（L287〜）。
  - API の呼び出しは `mobile-rn/src/features/organization/api.ts` L102〜110、`useOrganizations.ts` L60〜（`assignDelegate`・`revokeDelegate`）。
  - 【調査結果】`mobile-rn/src/app/(app)/` 配下の画面は Web（PC）とスマートフォンで共通のルートである。PC・スマートフォンで別々の画面を作る必要があるかは、レイアウトの確認が必要【未確認：画面幅ごとの表示】。
- 【事実】メンバー一覧 API `GET /organizations/{id}/members`（`ListOrganizationMembersUseCase` L48、Owner・団体管理者）は、各行に `role_key` を返す（`OrganizationMemberResult` L72）。
- 【事実】DB：割当は `stageart_memberships.role_key` の更新だけで、変更履歴のテーブルはない。

### 2.2 D-5 v16 との整合性

- 【PO決定】割当・解除できるのは団体 Owner と団体管理者だけ（⑤）。団体会計担当者自身、公演管理者・公演代理人・会計担当はできない。
- 【調査結果】既存の代理人の割当・解除は **Owner だけ**で、⑤（Owner と団体管理者）と実行者の範囲が違う。このため、既存の `delegates` API を流用せず、団体会計担当者用の UseCase・API を別に設ける必要がある。既存の代理人の権限は変えない。

### 2.3 技術的な選択肢（【提案】）

- UseCase：割当・解除の 2 つ（名前は実装時）。実行者の判定は `hasRole($executor, $organizationId, [OWNER, ORGANIZATION_MANAGER])`（メンバー管理の既存の組み合わせと同じ）。
- 対象の条件（案 A の場合）：ACTIVE の Membership で、`role_key` が `MEMBER` であること。`OWNER`・`ORGANIZATION_MANAGER` を対象にすると `changeRole` で役割が上書きされ、Owner・団体管理者の権限が失われるため拒否する（団体管理者が自分自身を割り当てる操作も含む）。解除は `role_key` が団体会計担当者のときだけ受け付け、`MEMBER` に戻す。
- API（パスは案）：`POST /organizations/{id}/accounting-viewers`、`DELETE /organizations/{id}/accounting-viewers/{personId}`。既存の `delegates` と同じ形にそろえる。
- 画面：メンバー管理画面の表に、団体会計担当者の列（チェックボックス）を加える。操作できるのは Owner・団体管理者。`roleLabel()` に表示名を加える。
- 案 B の場合は、割当の行の作成・削除になり、テーブル（DDL・Repository）が加わる。

---

## 3. メニュー表示判定と API 認可の共通機構（§11.3 の 3・5）

### 3.1 現状

- 【事実】団体メニューは画面側だけで判定している。`useNavMenu.ts` L74〜93 の `buildOrganizationContextItems(id, isOwner, accountingEnabled)` は、**`accounting_enabled` が真なら役割に関係なく「会計管理」を出す**（L89〜91）。遷移先は `/organizations/${id}/accounting`。`isOwner` は `GET /organizations` の `current_person_role === 'OWNER'`（L236〜237）。
- 【事実】サーバーは、団体の応答（`OrganizationResult`）で `accounting_enabled`（L95）と `current_person_role`（L99）を返す。会計管理メニューのための判定値は返していない。
- 【事実】既存の Jest：`useNavMenu.test.tsx` L116「shows 会計管理 only when the Organization has accounting_enabled」。
- 【事実】API 側の団体単位の判定は 2 系統ある。
  - Core 経由：`AuthorizationContract::canForOrganization(PersonId, OrganizationId, capability)` → `CoreAuthorizationAdapter::roleKeysGranting()` → `ProductionAuthorizationService::hasOrganizationRole()` → `OrganizationAuthorizationService::hasRole()`。会計モジュールが使う。
  - 直接：`OrganizationAuthorizationService::hasRole()`。団体モジュールの UseCase が使う（§1.1）。
- 【事実】`ModuleDependencyDirectionTest`（`plugin/tests/Core/ModuleDependencyDirectionTest.php` L52〜73）は、会計モジュールのディレクトリが `Person`・`PersonRepositoryInterface`・`ProductionAuthorizationService` などを import することを禁じる。会計モジュールは `hasRole` を直接使えない（例外は `PostJournalEntryUseCase`。L28〜35 の注記）。

### 3.2 D-5 v16 との整合性

- 【PO決定】メニュー：会計が有効、かつ Owner・団体管理者・団体会計担当者のときだけ表示（③・④・⑦）。公演単位の会計権限だけを持つ人と一般参加者には表示しない（⑦）。メニューの表示だけで認可しない。API でも判定する（⑦）。3 つの判定は互いに流用しない（§1.13・§1.19）。
- 【調査結果】現在のメニューは「会計が有効なら全員に表示」で、③・⑦と合わない。D-5 で変える必要がある（設計書 §2.3・§6.2 の記載どおり）。

### 3.3 技術的な選択肢（【提案】）

| 観点 | 案 | 影響 |
|---|---|---|
| API の判定 | `OrganizationCapability` に団体会計の閲覧用の定数を 1 つ加え、`roleKeysGranting` で `[OWNER, ORGANIZATION_MANAGER, 団体会計担当者]` に対応させる。団体会計専用 API は `canForOrganization` で判定する | 設計書 §3.3 の案 (a) の延長。会計モジュールの境界テストに適合する |
| D-1 との分離 | D-1 の決算確定の判定（設計書 §3.2）は、団体会計担当者を含まない別の定数（`[OWNER, ORGANIZATION_MANAGER]`）にする | 同じ定数を共有すると、団体会計担当者に決算確定の権限が付く（④・§10.2 に反する）。定数を分けることが前提 |
| メニューの判定値 | (i) サーバーが団体の応答に判定値（例：`can_view_organization_accounting`。名前は案）を加える。値は団体モジュールで `hasRole` と `isAccountingEnabled` から求める。(ii) 画面が `current_person_role` と `accounting_enabled` から求める | (i) は判定をサーバーに置き、画面に役割の一覧を持たせない（設計書 §6.2 の【提案】と同じ）。(ii) は API の変更が不要だが、役割の一覧を画面にも持つことになる。(i) を推奨 |
| 一致の保証 | メニューの判定と API の判定で、許可する役割の一覧を 1 か所に定義する（例：`RoleKey` 側の定数）。判定の処理自体は別々に置く | ⑦の「表示判定と API 認可を整合させる」と「流用しない」を両立する。テストで、全区分についてメニューと API の結果が一致することを確認する |

---

## 4. 団体会計専用の一覧・詳細 API の配置候補と既存 API との関係（§11.3 の 6・7）

### 4.1 現状

- 【事実】既存の団体会計 API：`GET /organizations/{id}/production-results`（`AccountRestController.php` L64〜72、`ListOrganizationProductionResultsUseCase`）。Owner だけ（L84、`OrganizationCapability::OWNER`）。**`accounting_enabled` を確認していない。** `closing_confirmed` は COMPLETED・ARCHIVED から求めている（L137）。テスト：`ListOrganizationProductionResultsUseCaseTest.php`、Jest：`web-organization-accounting*.test.tsx`。
- 【事実】`Application/OrganizationAccounting` は `ModuleDependencyDirectionTest` の `ACCOUNTING_MODULE_DIRECTORIES` に含まれていない（L52〜63）。現在の import は Core の契約と Domain の値オブジェクトなど（`ListOrganizationProductionResultsUseCase.php` L7〜20）で、禁止対象の import はない。`Application\Organization\OrganizationNotFoundException` を 1 つ import している。
- 【事実】Slug から対象を特定する手段：Repository には `OrganizationRepositoryInterface::findBySlug`（L13）・`ProductionRepositoryInterface::findBySlug`（L40）がある。Core の契約には Slug から ID を求めるメソッドがない。ID から Slug を求める `ProductionContextContract::getProductionPublicSlugs()`（L71）はある。
- 【事実】`ProductionSummary`（Core の DTO）は `id`・`name`・`status`・`capacity`・`performanceDurationMinutes` だけで、`slug`・`accounting_status`・`completed_at` を持たない。
- 【事実】REST のルート：`/organizations/(?P<id>[^/]+)` は任意の文字列に一致する（`OrganizationRestController.php` L159）。新しいパス `/organization-accounting/...` は先頭が違うため衝突しない。
- 【事実】団体 Slug の予約語 `OrganizationSlug::RESERVED`（L19〜38）は Web アプリのトップレベルのルート名を列挙する設計である。`organization-accounting` は現在含まれていない。【未確認】DB に同じ Slug の団体があるか（DB を参照していない）。

### 4.2 D-5 v16 との整合性

- 【PO決定】団体会計画面は専用 API だけを使う（§1.12・§1.15）。区分 B の閲覧を既存の公演会計 API に加えない。対象は COMPLETED かつ CONFIRMED。対象データの所属を確認する（§6.3.3 の手順 7）。既存の公演別実績 API は Owner だけのまま、対象を団体会計明細に合わせ、会計無効なら拒否する（§1.14・§1.16 の 1）。
- 【調査結果】現在の `production-results` は会計無効の確認がなく、対象も全公演のため、D-5 で §1.14・§1.16 の 1 に合わせる変更が必要である（設計書の記載どおり）。

### 4.3 技術的な選択肢（【提案】）

- 配置：
  - UseCase は `Application/OrganizationAccounting` に置き、このディレクトリを `ACCOUNTING_MODULE_DIRECTORIES` に加えて境界テストの対象にする。現在の import は禁止対象に触れていないため、加えても既存のコードは失敗しない見込み【未確認：テストは実行していない】。
  - REST は新しいコントローラー（例：`OrganizationAccountingRestController`。名前は案）に分け、`AccountRestController` の既存のルートは変えない。
- Core の契約の拡張：Slug による特定と、`accounting_status`・`completed_at`・Slug の受け渡しのため、次のどちらかが必要である。
  - (i) 専用のメソッドと DTO を加える（例：`ProductionContextContract` に「団体会計の対象の公演を Slug で求める」メソッド、`OrganizationContextContract` に「Slug から団体 ID を求める」メソッド）。
  - (ii) 既存の `ProductionSummary` に項目を加える。`ProductionSummary` は他のモジュールも使うため、影響範囲が広い。
  - (i) を推奨する。
- 読み取り処理の共有：既存の閲覧 UseCase（`GetProductionAccountingSummaryUseCase` L99、`GetProductionAccountingDetailUseCase` L79、`ListBudgetsUseCase` L58、`ListExpensesUseCase` L74〜76、`ListJournalEntriesUseCase` L62、`GetProductionSettlementSummaryUseCase` L72）は、いずれも先頭で公演の権限を判定している。判定を変えずに、判定の後ろの読み取り・組み立て部分を、権限判定を持たない Query に切り出して共有する（設計書 §6.3.3 の【提案】と同じ）。
- Settlement との連携：`GetProductionSettlementSummaryUseCase` は `Application/Settlement` にあり、`ACCOUNTING_MODULE_DIRECTORIES` に含まれていない。精算の区画は、Settlement 側に権限判定を持たない読み取り処理を切り出して、団体会計専用 API から呼ぶ方式が考えられる。モジュール間の依存の向きは実装時に確認する【未確認：Settlement モジュールの依存の規則】。
- 403 と 404 の使い分けは設計書 §6.3.3・§11.3 の 7 のとおり未決。

---

## 5. 既存の公演会計画面・API との権限分離（§11.3 の 5・6）

### 5.1 現状

- 【事実】公演の権限判定 `ProductionAuthorizationService::hasProductionCapability()`（L300〜305）は、公演管理者、公演の担当の役割の権限（`RolePermissions`）、公演代理人の会計 4 権限（`PROXY_MANAGER_CAPABILITIES` L328〜333）だけを見る。**団体の Membership の役割は見ない。**
- 【事実】既存の公演会計 API の判定
  - `GET /productions/{id}/accounting`（`GetProductionAccountingSummaryUseCase` L99）：公演のメンバーなら誰でも可（`isProductionMember`）。
  - `GET /productions/{id}/budget-actuals`（`GetProductionAccountingDetailUseCase` L79）：`AccountingCapability::MANAGE`。
  - 予算一覧（`ListBudgetsUseCase` L58）・仕訳一覧（`ListJournalEntriesUseCase` L62）：`AccountingCapability::MANAGE`。
  - 経費一覧（`ListExpensesUseCase` L74〜76）：`APPROVE_EXPENSE` は全件、それ以外の公演メンバーは本人分（H-6）。
  - 精算サマリー（`GetProductionSettlementSummaryUseCase` L72）：`SettlementCapability::MANAGE`。
- 【事実】`accounting_enabled` を確認しているのは `CheckInProcessor` L246 と `ApproveExpenseUseCase` L125 だけで、上の閲覧 API はどれも確認していない。
- 【事実】公演メニューの会計項目は `can_manage_accounting`（`ProductionResult` L190・L219）で出し分けている。公演画面の会計タブは全員に表示される（設計書 §2.3）。
- 【事実】テスト：`GetProductionAccountingSummaryUseCaseTest.php`、`GetProductionAccountingDetailUseCaseTest.php`、`ResponsibilityMatrixAuthorizationTest.php`、Jest の `production-accounting-menu-*.test.tsx`（3 件）、`web-production-settlement-*.test.tsx`（3 件）。

### 5.2 D-5 v16 との整合性

- 【PO決定】区分 A（公演会計）の判定は変えない。団体会計担当者であることでは許可しない（④・§1.17）。公演単位の会計権限は、団体会計メニューと団体会計専用 API の権限を与えない（⑦）。
- 【調査結果】`hasProductionCapability` は団体の役割を見ないため、団体会計担当者を（案 A・案 B どちらでも）加えても、既存の公演会計 API の結果は変わらない。新しい値を `RolePermissions::MAP` に加えないことが条件である（§1.3 の d）。
- 【調査結果】設計書が D-5 で変えるとしている既存 API の変更（`GET /productions/{id}/accounting` から一般参加者〔区分 C〕を外す、会計無効時に拒否する。§4.1・§4.3）は、上の現状から必要であることを確認した。

### 5.3 技術的な選択肢（【提案】）

- 区分 A の判定（公演会計）と区分 B の判定（団体会計）を別のクラス・メソッドに置き、一方から他方を呼ばない（設計書 §3.2 の【提案】と同じ）。区分 B の判定は §3.3 の新しい `OrganizationCapability` の定数を使い、区分 A の判定は既存の `canForProduction` を使う。
- 分離のテスト：団体会計担当者・団体管理者・Owner（担当外）について、既存の公演会計 API が拒否されること、公演単位の会計権限だけを持つ人について、団体会計専用 API が拒否されること（担当公演が COMPLETED かつ CONFIRMED でも）を、設計書 §8.1 の計画どおり加える。

---

## 6. `completed_at` の記録方法と Lifecycle の遷移処理（§11.3 の 9）

### 6.1 現状

- 【事実】遷移表 `Production::ALLOWED_TRANSITIONS`（`Production.php` L454〜460）：PLANNING → ACTIVE・CANCELLED、ACTIVE → COMPLETED・CANCELLED、COMPLETED → ARCHIVED、ARCHIVED・CANCELLED → なし。許されない遷移は `transitionTo()`（L511〜）が `InvalidArgumentException` にする。
- 【事実】`Production::complete()`（L486〜489）は `transitionTo(COMPLETED)` だけで、日時を記録しない。`archive()` は L495〜498。
- 【事実】公演を COMPLETED にする処理は `CompleteProductionUseCase` L109 だけ（`->complete()` を検索して確認）。順序：`canCompleteProduction`（L87、公演管理者だけ）→ トランザクション（L100〜）→ `findByIdForUpdate` → `guardSettlementComplete`（L107）→ `complete()` → `save()`（L110）→ RESERVED の予約を取り消す（L114〜116）。
- 【事実】`stageart_productions` に完了日時の列はない（`Installer.php` L302〜342。日時列は `published_at` 系、`ticket_*_at`、`created_at`・`updated_at`）。`completed_at` という列名は、招待送信のテーブル（`Installer.php` L471）に既にある。
- 【事実】`WordPressProductionRepository::save()`（L30）は公演の各列を 1 回の UPDATE で書く。読み込みは `hydrate()`（L213）。`Production::reconstitute()` は L232〜。
- 【事実】テスト：`ProductionLifecycleUseCaseTest.php` に完了処理の 20 件以上のテストがある。例：`test_a_production_update_waiting_for_completion_keeps_it_completed`（L754）、`test_a_second_concurrent_completion_is_refused_after_the_first_commits`（L655）、`test_archiving_a_non_completed_production_is_rejected`（L230）。

### 6.2 D-5 v16 との整合性

- 【PO決定】項目名は `stageart_productions.completed_at`、保存形式は UTC の `DATETIME NULL`、完了日時は最初に完了処理を実行した日時、既存の遷移ルールを維持（設計書 §5.3.1）。D-5 の責任範囲で、D-1 は変更しない（§5.6）。
- 【調査結果】COMPLETED にする経路が `CompleteProductionUseCase` の 1 つだけで、COMPLETED → COMPLETED の遷移は例外になるため、`complete()` の中で日時を記録すれば「最初の完了日時」が保たれる。設計書 §5.3.3 の【提案】と矛盾する事実は見つからなかった。

### 6.3 実装時の注意点（【調査結果】と【提案】）

- 保存の上書き：`save()` は全列を書くため、`hydrate()`・`reconstitute()` で `completed_at` を読み込まないと、完了後の公演の更新（例：公演情報の編集）で `completed_at` が NULL に上書きされる。読み込み・保存の両方に加え、既存のテスト L754 と同じ形で「完了後の更新で `completed_at` が変わらない」テストを加えることを提案する。
- 時刻の扱い：設計書 §5.3.3 の【提案】（時刻を引数で渡してテストで固定する、UTC で明示的に保存・復元する）は、既存の構造で実現できる。
- スキーマ：`completed_at`（と `accounting_status`）の追加は `SchemaUpgrader` の次のバージョン（現在 `1.49.0`）で行う。番号は未決（§5.4・§11.3）。D-1 はその次の番号を使う（設計書 §5.6）。
- ARCHIVED：`complete()` に日時の記録を加えても、`archive()` の遷移には影響しない。ARCHIVED の廃止は D-1 の範囲（D-1 設計書 §10.1）で、D-5 は前提にしない。

---

## 7. `plugin/scripts/seed_web_beta.php` と ARCHIVED 廃止方針の整合性（設計書 §11.4）

### 7.1 現状

- 【事実】`seed_web_beta.php` は、3 つ目の公演（Slug `sample-last-years-show`）を作り、公演管理者として次の 3 つを順に呼ぶ（L282〜287）。
  - `PATCH /stageart/v1/productions/{id}/activate`
  - `PATCH /stageart/v1/productions/{id}/complete`
  - `PATCH /stageart/v1/productions/{id}/archive`
- 【事実】このため、**Seeder は ARCHIVED への遷移 API を使っている。** 結果は「Production (published, 終了済み/ARCHIVED)」として出力され（L287）、最後の一覧にも「ARCHIVED」と表示する（L301）。
- 【事実】Seeder の `call()`（L29〜40）は、API がエラーを返すと `ERROR ...` を出力するだけで、処理を止めない。
- 【事実】`docs/testing/SeedData.md` L28 は、この公演を「published then lifecycle-completed to ARCHIVED」と説明している。
- 【事実】`seed_web_beta_cleanup.php` には ARCHIVED・archive の記述はない。
- 【事実】Seeder の先頭（L22）は ConoHa の dev 環境のパス（`wp-load.php`）を直接読み込む。dev／デモ環境専用である（L14）。
- 【事実】D-1 設計書 §10.1 の第1段階の廃止対象には、`PATCH /productions/{id}/archive`（`ProductionRestController` L172〜）、`ArchiveProductionUseCase`、画面（`productions/[id]/index.tsx`、`features/production/api.ts`・`useProductions.ts`）、テストが挙がっているが、**Seeder と `SeedData.md` は挙がっていない。**

### 7.2 影響（【調査結果】）

- D-1 の第1段階で `archive` のルートを削除すると、Seeder の `PATCH .../archive` は「ルートがない」というエラーになる。`call()` は処理を止めないため Seeder は最後まで動くが、次のようになる。
  - 公演は COMPLETED のまま残る（ARCHIVED にならない）。
  - 出力の「ARCHIVED」表示と `SeedData.md` の説明が実際と食い違う。
  - 実行のたびに `ERROR PATCH .../archive` が出力される。
- D-5 との関係：D-5 の実装後、この公演は `complete` の時点で `completed_at` が記録される。`accounting_status` は既定の OPEN のままで、Seeder は団体の会計を有効にしていない（`accounting_enabled` の指定がない）ため、団体会計明細には出ない。D-5 の動作には影響しない。

### 7.3 選択肢（【提案】。どれを採るかは D-1 側の判断）

| 案 | 内容 | 影響 |
|---|---|---|
| (i) | D-1 の第1段階の廃止対象に、Seeder の `archive` の呼び出し（L285）と出力・`SeedData.md` の記述の修正を加える | D-1 設計書 §10.1 の対象の追加になる。D-1 の作業範囲の判断 |
| (ii) | Seeder は変えず、エラーの出力を許容する | Seeder の出力と説明が実際と食い違ったまま残る |

- D-5 はこの件について仕様を追加しない。D-1 設計書と D-1 の既決定方針（ARCHIVED の廃止）も変えない。

---

## 8. 現時点で確定できる事項・未確認事項・PO 判断候補

### 8.1 現時点で確定できる事項（【事実】に基づく）

1. 対象ブランチのコードは `5977d1c` と同一で、設計書第16版の【事実】（§2・§3.3・§5.3.2・§5.3.3・§6.3.1）は現在のコードと一致している。今回の調査で、設計書の【事実】と矛盾する点は見つからなかった。
2. 団体の役割は 1 Membership・1 役割で、団体管理者は `RoleKey` の値で表している。
3. 既存の代理人の割当・解除は Owner だけで、PO 決定⑤（Owner と団体管理者）とは実行者が違うため、別の UseCase・API が必要である。
4. 団体メニューの「会計管理」は、現在は会計が有効なら全員に表示されており、PO 決定③・⑦に合わせる変更が必要である。
5. 公演の権限判定は団体の役割を見ないため、団体会計担当者の追加で既存の公演会計 API（区分 A）の結果は変わらない（新しい値に `RolePermissions` の権限を与えない場合）。
6. 公演を COMPLETED にする経路は `CompleteProductionUseCase` の 1 つだけである。
7. Seeder は `PATCH /productions/{id}/archive` を使っており、D-1 設計書 §10.1 の廃止対象には挙がっていない（設計書 §11.4 の確認事項への回答）。

### 8.2 未確認事項・追加調査が必要な事項

| # | 事項 | 理由 |
|---|---|---|
| 1 | 本番・Dev の MySQL の `sql_mode`（`role_key` に 20 文字を超える値を書いたときの動作） | 環境に接続していない |
| 2 | 団体 Slug `organization-accounting` を持つ既存の団体の有無 | DB を参照していない |
| 3 | 公演の担当の役割として団体の役割（`OWNER` など）を割り当てられないようにする処理の有無（REST の引数の検証を含む全経路） | Application 層では確認できなかった。全経路は未確認 |
| 4 | `Application/OrganizationAccounting` を境界テストの対象に加えたときにテストが通るか | テストを実行していない（import の目視では禁止対象なし） |
| 5 | Settlement モジュールの依存の規則と、団体会計専用 API から精算の読み取り処理を呼ぶときの依存の向き | 規則を定める文書・テストを今回は特定できなかった |
| 6 | メンバー管理画面・団体会計画面の PC とスマートフォンでの表示（画面幅ごとのレイアウト） | 画面を動かしていない |
| 7 | 元の作業ツリーの未コミットの変更（`organizations/[id]/members.tsx`・`accounting.tsx`、`useNavMenu.ts` など）と D-5 の変更の重なり | 対象ブランチに含まれないため調査範囲外とした |
| 8 | Dev・本番の既存データ（ARCHIVED の公演の件数、`ORGANIZATION_MANAGER` の人数など） | DB を参照していない |

### 8.3 PO 判断が必要になる可能性がある事項（候補。現時点で PO 判断を求めるものではない）

1. **団体会計担当者と団体管理者・Owner の兼任**（§1.3 の案 A の b）：案 A では兼任できない。団体会計担当者を団体管理者にしたあと、団体管理者を解除したときに団体会計担当者に戻すか（既存の解除処理では一般メンバーに戻る）。Owner 交代で旧 Owner を一般メンバーにする既存の動作も同じ。閲覧範囲は変わらないが、割当の状態の扱いとして判断が必要になる可能性がある。
2. **案 A か案 B か**（§1.3）：案 B を採る場合、既存文書（`RoleKey.php` の注記、`Organization.md` の「1 Membership に複数の役割を付けない」）との関係の整理が必要になる。
3. **Seeder の扱い**（§7.3）：D-1 の第1段階の廃止対象に Seeder を加えるか。D-1 側の判断事項で、D-5 では決めない。
4. **団体管理者の `OrganizationCapability::MEMBER` からの除外**（§1.3 の c）：既存の状態で、団体管理者は `GET /organizations/{id}/accounts` を使えない。D-5 の範囲外で、D-5 では変えない。意図した動作かの確認が必要になる可能性がある。
5. 団体会計担当者の画面上の表示名（メンバー管理画面の役割の表示）。

---

## 9. 実装に進むための前提条件

1. 設計書 §11.3 の未決の技術事項（9 項目）について、本書の【提案】を含めて PO の承認を得ること。少なくとも次の事項。
   - 団体会計担当者の実装方式（案 A・案 B）と、案 A の場合の値の名前（20 文字以内か、列を広げるか）
   - `OrganizationCapability` の拡張方法と、D-1 の決算確定用の判定と定数を分けること
   - メニューの判定値の受け渡し方法
   - 団体会計専用 API の配置・パス・応答・403／404、Core の契約の拡張方法
   - `completed_at` の Domain・API での扱いとスキーマのバージョン番号
   - 既存の団体会計管理画面から新画面への移行方式
2. §8.3 の 1（兼任と解除後の状態）について、判断が必要かを PO が確認すること。
3. §8.2 の未確認事項のうち、1・2・8（環境・DB の確認）を、PO の許可を得て実施すること。D-5 の実装は Dev・本番への接続を伴わない範囲で進められるが、スキーマ変更の適用前には確認が必要である。
4. 設計書 §11.4 の Seeder の件（§7）の扱いを、D-1 の作業との横断事項として決めること。
5. D-1 との責任分界（`accounting_status` の値の変更・`closing_confirmed` の判定変更・ARCHIVED の廃止は D-1、`completed_at` と列の追加は D-5、スキーマのバージョンは D-5 が先）を変えないこと。
6. 実装用のブランチの基点と、元の作業ツリーの未コミットの変更（§8.2 の 7）との関係を整理すること。
7. 実装の着手そのものについて、PO の承認を得ること（本書は実装の承認ではない）。

---

## 10. 改訂履歴

| 日付 | 内容 |
|---|---|
| 2026-12-09 | 初版（D-5 段階0 技術調査。対象ブランチ `docs/d5-accounting-information-access-v16`、HEAD `3b9ca31`） |
