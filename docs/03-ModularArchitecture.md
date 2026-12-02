# StageArt Modular Architecture

## 1. Purpose

StageArtは、舞台活動全体を支援する統合プラットフォームとして開発する。

StageArtは独立したアプリケーションであり、独自のAPI・DB・認証・Webクライアント・モバイルクライアント・Background Workerを所有する。WordPressは必須ランタイムではなく、現在の実装に残るWordPress依存は将来の移行対象である（`docs/10-Architecture/SystemBoundary.md`、`docs/architecture/CoreModuleArchitecture.md` §12）。

Ticket / Rehearsal / AccountingなどのModuleは、StageArtアプリケーション内部の機能単位である。責務を分け、Contractで境界を明確にし、依存関係を制御し、テストと保守を独立して行えるようにするため、StageArtは「すべての機能をCoreへ直接実装する」構造を採用しない。

今後の設計では、StageArt内部の基盤機能を **Core Module** とし、業務機能は可能な限り独立した **Domain Module** として境界を明確にする。

> 用語注記：本文書の旧版では内部基盤を「StageArt Core」と表記していた。これはStageArt内部のCore Module（`plugin/src/Core/` を含む）を指し、別プロジェクトのWordPressプラグインであるStageArtCoreとは無関係である。
>
> 過去の構想（現行方針として不採用）：旧版の本節は「一部の業務機能をStageArt本体から独立して提供し、既存の劇団WebサイトやWordPressサイトでも利用できる製品として販売できるようにする」ことを目的に掲げていた。Moduleを独立したWordPressプラグインとして販売・配布する構想は、現行方針として採用しない（§7参照）。

本方針は今後の実装における正式なBluePrintである。

---

## 2. Architecture Overview

```text
StageArt Platform
│
├── Core Module
│   ├── Identity / User
│   ├── Public Profile
│   ├── Organization
│   ├── Production / Activity
│   ├── Membership
│   ├── Role / Permission
│   ├── Notification
│   ├── Search / Public Discovery
│   └── Shared Platform Interfaces
│
└── Domain Modules
    ├── Ticket Management Module
    ├── Rehearsal Management Module
    └── Accounting Management Module
```

将来的には追加モジュールを増やすことを妨げない。

---

## 3. Core Module

Core Moduleは、StageArtというプラットフォームそのものを成立させる、StageArtアプリケーション内部の共通基盤である。

### Coreに含めるもの

- User / Identity
- User Profile
- Organization
- Production / Activity
- Membership
- Role / Permission
- Invitation / Membership Join Flow
- Notification基盤
- Public Page / Discovery基盤
- Organization / Productionを識別するSlug等の共通識別子
- モジュールが利用する共通インターフェース

### Coreに直接密結合させないもの

以下の業務領域は、Production等のEntityへフィールドやロジックを直接追加して肥大化させない。

- Ticket Management
- Rehearsal Management
- Accounting Management

---

## 4. Domain Module Policy

各業務モジュールは、自身の業務責務を持つ。

### Ticket Management Module

例：

- Ticket Type
- Ticket Price
- Reservation
- Customer / Purchaser
- Sales
- Check-in
- Ticket Status

### Rehearsal Management Module

例：

- Rehearsal Schedule
- Rehearsal Session
- Rehearsal Location
- Attendance Requirement
- Attendance Response
- Attendance Summary
- Member Availability

### Accounting Management Module

例：

- Budget
- Expense
- Income
- Reimbursement Request
- Reimbursement Approval
- Settlement

モジュール内部の業務ルールは、可能な限りCore固有のUIや画面構造に依存しない。

---

## 5. Dependency Direction

依存方向を以下の原則とする。

```text
Application / UI
        ↓
Domain Module
        ↓
Core Interface
        ↑
Core Adapter
```

Coreが個別モジュールの内部実装を直接参照する構造は避ける。

悪い例：

```text
Production
├── rehearsalDate
├── rehearsalAttendance
├── ticketPrice
├── reservation
└── reimbursement
```

推奨例：

```text
Production
└── Production ID / Shared Context

Rehearsal Module
├── Rehearsal
├── Attendance
└── productionId / Context Provider

Ticket Module
├── Ticket
├── Reservation
└── productionId / Context Provider

Accounting Module
├── Expense
├── Reimbursement
└── productionId / Context Provider
```

Productionとの関連は必要だが、Production Entity自体を各モジュールの業務項目で肥大化させない。

---

## 6. Shared Interfaces / Ports

各モジュールは、StageArt固有Entityの内部実装へ直接依存するのではなく、必要な能力をInterface / Portとして定義することを原則とする。

概念例：

```text
ProductionContextProvider
- getProduction(id)
- getOrganization(id)
- getParticipants(productionId)
- canManageProduction(userId, productionId)
```

Rehearsal Moduleは、必要なProduction情報や参加者情報を、このような契約を通じて取得する。

StageArtではCore Module側のCore Adapter（`plugin/src/Core/Adapter/Core*Adapter`）がこれを実装する。

Interfaceを介することで、Rehearsal ModuleはCore Moduleの内部実装（Repository・Entity）にも、現在のWordPress依存の実行環境にも直接依存しない。StageArtの独立した実行環境へ移行する際は、Interfaceの背後にあるCore Adapterや外側のInfrastructureを差し替えればよく、Moduleの業務ロジックは変更しない。

```text
                 Rehearsal Module
                         │
              Production Context Interface
                         │
                   Core Adapter
                         │
                   Core Module
```

旧版の図では、Interfaceの実装先として「StageArt Core」と並べて「WordPress Adapter」を描き、別ホスト（WordPress）向けにModuleを再利用する構想を示していた。これは過去の構想であり、現行方針として採用しない。WordPressとの連携が必要な場合も、それはStageArtの外側にある任意の外部連携（Integration Adapter）として扱う（`docs/10-Architecture/IntegrationArchitecture.md`）。

Ticket / Accountingについても同様の考え方を採用する。

---

## 7. Module境界を維持する目的（旧：WordPress Plugin Portability）

Module境界を維持する目的は、次の2点である。

1. StageArt内部の保守性：Moduleごとに責務を分け、Contractで境界を明確にし、依存関係を制御し、テストと保守をModule単位で独立して行えるようにする。
2. 独立した実行環境への移行可能性：現在のBackendに残るWordPress依存（Repository実装、REST登録、認証、Schema管理など）を、Domain Moduleの業務ロジックを変えずにStageArt自身の実行環境へ置き換えられるようにする（`docs/architecture/CoreModuleArchitecture.md` §12）。

このため、現在から以下を独立させておく。

- Domain Model
- Business Rule
- API Contract
- Validation Rule
- Test Case
- UX Specification
- Data Ownership

Module境界・Contractのバージョン管理も、StageArt内部の保守性を目的として扱う。Moduleを独立した製品としてリリースすることを前提としない。

### 過去の構想（現行方針として不採用）

本節は旧版では「WordPress Plugin Portability」と題し、将来的な販売構想として以下の個別製品化を想定していた。

- StageArt Ticket Management for WordPress
- StageArt Rehearsal Management for WordPress
- StageArt Accounting Management for WordPress

Moduleを独立したWordPressプラグインとして販売・配布するこの構想は、現行方針として採用しない。同構想を具体化した `docs/architecture/StageArtDeliveryModel.md` も2026-11-30にSupersededとした。

---

## 8. Current Implementation Priority

現時点で最も重要なのは、これから実装する **Rehearsal Management** をCore Moduleへ直接埋め込まないことである。

今後のRehearsal実装では、最低限以下を明確にする。

1. Rehearsal Moduleが所有するEntity
2. Rehearsal Moduleが所有するBusiness Rule
3. Core Moduleから取得する情報
4. Coreとの接続Interface
5. API境界
6. Database上のデータ所有責任

Web β版では実装を過度に抽象化して開発速度を落とす必要はない。

ただし、後から切り出せない密結合を新たに作らないことを優先する。

---

## 9. Data Ownership Principle

データは可能な限り「どのモジュールが責任を持つか」を明確にする。

例：

| Data | Owner |
|---|---|
| User | Core Module |
| Organization | Core Module |
| Production / Activity | Core Module |
| Membership | Core Module |
| Rehearsal | Rehearsal Module |
| Attendance | Rehearsal Module |
| Ticket | Ticket Module |
| Reservation | Ticket Module |
| Expense | Accounting Module |
| Reimbursement | Accounting Module |

他モジュールのデータを直接更新することは避け、必要に応じてAPI / Interface / Event等の明確な境界を使用する。

---

## 10. API Policy

今後のBackend APIでは、Moduleの責務が判別できる構造を維持する。

概念例：

```text
/core/organizations
/core/productions
/core/memberships

/rehearsal/rehearsals
/rehearsal/attendance

/tickets/ticket-types
/tickets/reservations

/accounting/expenses
/accounting/reimbursements
```

実際の既存API構造を不用意に全面変更する必要はない。

ただし、新規機能ではDomain Moduleの境界を意識し、既存構造との整合性を確認する。

---

## 11. Application Structure

将来的には以下の概念的構造を目指す。

```text
/apps
├── stageart-web
└── stageart-mobile

/core
├── identity
├── organization
├── production
└── membership

/modules
├── ticket
├── rehearsal
└── accounting

/docs
├── architecture
├── modules
└── testing
```

旧版の概念構造には `/docs/wordpress-portability` を含めていたが、WordPress向けModule製品化の構想（§7）を採用しないため、現行の概念構造からは外した。

ただし、現時点のGitHub構造をこの形へ即時全面リファクタリングすることは必須ではない。

既存構造を尊重しながら、今後の変更で論理的なModule Boundaryを維持する。

---

## 12. Implementation Rule for Claude / Future Developers

新機能を実装する前に、以下を確認する。

1. この機能はCore Moduleか、Domain Moduleか。
2. 他のDomain Moduleからも独立して利用・テストできる責務か。
3. Core固有Entityの内部構造に直接依存していないか。
4. 必要な依存関係をInterface / API境界として表現できるか。
5. データのOwnerが明確か。
6. WordPress APIなど現在の実行環境固有の実装に、Domain Moduleの業務ロジックが依存していないか（StageArtの独立した実行環境へ移行してもModuleを変えずに済むか）。

特にTicket / Rehearsal / Accountingを実装する際は、このBluePrintを確認すること。

---

## 13. Final Policy

StageArtは統合プラットフォームとして機能を提供する。

同時に、Ticket / Rehearsal / Accountingは、StageArtアプリケーション内部で責務と境界が明確なDomain Moduleとして設計する。

そのため、今後の正式方針を以下とする。

> **Core Moduleは舞台活動プラットフォームの共通基盤を担い、Ticket・Rehearsal・Accountingは明確なDomain Boundaryを持つStageArt内部のモジュールとして設計する。各モジュールはCoreとの契約を通じて連携し、StageArt内部の保守性と、WordPressに依存しない独立した実行環境への移行可能性を維持する。**

旧版の最終方針は「将来的にはWordPress等の別ホスト向けAdapter / Pluginとして再実装・製品化できる構造を維持する」としていたが、WordPress向けの製品化は現行方針として採用しない（§7）。
