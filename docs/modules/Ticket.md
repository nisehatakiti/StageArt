# Performance & Ticket Module

Status: **Forward-looking architecture Blueprint — partially superseded by the actual implementation. See "Implementation Status" below before trusting anything else in this document as a description of current code.**

This Module is not a standalone "ticket sales feature". It is the module that owns the operational chain from a StageArt Production to its individual performance sessions and the tickets sold or reserved for those sessions.

## Confirmed Canonical Structure

The canonical relationship is:

```text
Organization
↓
Project
↓
Production
↓
PerformanceSession（公演回）
↓
Ticket / TicketType / TicketPrice
↓
Reservation
↓
IssuedTicket
↓
CheckIn
```

`Production` remains a **Core Module** concept (StageArt's internal Core Module; unrelated to the separate StageArtCore WordPress plugin project).

`PerformanceSession` and all ticketing concepts below it belong to this Module.

The Module must therefore be designed as **Performance & Ticket Module**, not as an isolated Ticket-only module.

## Responsibility

This Module owns:

- PerformanceSession（公演回）
- Ticket / TicketType
- TicketPrice
- Reservation
- IssuedTicket
- CheckIn
- QRTicket
- Ticket sales and capacity rules
- Session-specific availability and ticket settings

The module is responsible for turning one Production into one or more concrete public performance sessions.

Example:

```text
Production
「12人のうかれる人々」

├─ PerformanceSession
│  2026/10/10 14:00
│
├─ PerformanceSession
│  2026/10/10 19:00
│
├─ PerformanceSession
│  2026/10/11 14:00
│
└─ PerformanceSession
   2026/10/11 19:00
```

Each PerformanceSession may have its own TicketTypes, prices, sales availability and capacity.

## Core / Module Boundary

### Core Module owns

- Organization
- Project
- Production
- Person / Identity
- Membership
- Production authorization
- Production context

### Performance & Ticket Module owns

```text
Production reference
        ↓
PerformanceSession
        ↓
TicketType / Ticket / TicketPrice
        ↓
Reservation
        ↓
IssuedTicket / CheckIn / QRTicket
```

The Module must never redefine or duplicate `Production`.

A PerformanceSession always belongs to exactly one Production through the Production ID provided by Core Contracts.

## Why PerformanceSession belongs with Ticket

The relationship between a Production and its concrete public performances is part of the same business capability as ticket management.

Without PerformanceSession, Ticket would have to invent its own event/date structure.

Keeping them together gives the module one coherent responsibility inside StageArt:

```text
Event / Production
↓
Performance Sessions
↓
Tickets
↓
Reservations
↓
Check-in
```

The Core Module provides the Production context; the module owns everything from PerformanceSession downwards.

## Module Context (formerly "WordPress Plugin Reuse Goal")

The module is an internal functional unit of the StageArt application. It runs only inside StageArt:

```text
Core Module
    ↓ Contract
Performance & Ticket Module
```

The module receives Production, Identity, Membership and Authorization information through Core Contracts.

The module itself must not depend on Core Module concrete entities or WordPress-specific business models. The purpose is StageArt's own maintainability and the ability to move StageArt to its own, WordPress-independent runtime without changing the module's business logic (`docs/architecture/CoreModuleArchitecture.md` §12).

> **Past concept (not adopted as current policy).** Earlier versions of this section described a "WordPress Plugin Reuse Goal": packaging this module as a single commercial **Performance & Ticket Plugin** for WordPress, with a "StageArt mode" (hosted by StageArt Core) and a "Standalone WordPress mode" (hosted by a WordPress host / Event adapter, so another WordPress plugin could provide the Event/Production context). Selling or distributing modules as independent WordPress plugins is not adopted under the current policy; StageArt is an independent application and WordPress is at most an optional external integration. "StageArt Core" in that wording meant StageArt's internal Core Module, not the separate StageArtCore project.

## Core Contract Usage

When implementation begins, the module should depend only on `StageArt\Core\Contract\*`, never directly on Core Domain or Infrastructure classes.

Expected StageArt contracts include:

- `IdentityContract`
- `ProductionContextContract`
- `MembershipContract`
- `AuthorizationContract`
- `NotificationContract`

The existing generic capability mechanism must be used. Core must not gain a new module-named method such as `canManageTickets()`.

Example capability:

```text
TicketCapability::MANAGE
→ Ticket.Manage
```

Production authorization is evaluated through:

```text
AuthorizationContract::canForProduction(
    personId,
    productionId,
    TicketCapability::MANAGE
)
```

### Reverse direction: if Core ever needs Ticket-owned data

Phase 4 §1 established a second, reverse-direction pattern alongside
`StageArt\Core\Contract\*`, proven for Rehearsal:
`GetMyDashboardUseCase` needed "upcoming Rehearsals" data it must not
resolve via `RehearsalRepositoryInterface` directly, so Core defined
`Application\Dashboard\UpcomingRehearsalProviderInterface` (a Port
Core owns, since Core is the consumer) and Rehearsal supplied the one
implementation (`RehearsalUpcomingRehearsalProvider`), exposed through
`RehearsalModuleBootstrap`.

If a future Dashboard/Admin Console feature needs Performance & Ticket
data (e.g. "upcoming Performance Sessions", "recent ticket sales") that
Core itself must aggregate, the same pattern applies: Core defines a
narrowly-named Port in its own Application namespace (never named
after "Ticket Module" - named after what Core's consumer actually
needs, e.g. `UpcomingPerformanceSessionProviderInterface`), and a
future `PerformanceTicketModuleBootstrap` supplies the implementation.
Do **not** build this Port speculatively before a real Core-side
consumer exists - see `docs/architecture/WordPressPluginModuleBoundary.md`
§15 for why the Dashboard case deliberately stayed a single-producer
inversion rather than a multi-Module registry.

## PerformanceSession Domain Rules

A PerformanceSession represents one concrete occurrence of a Production.

Expected information includes:

- Production ID
- Session date
- Opening time
- Start time
- End time when applicable
- Venue reference when applicable
- Session status
- Capacity when applicable
- Public visibility / sales availability

A Production may have zero or more PerformanceSessions.

A Ticket must be associated with a PerformanceSession rather than directly representing an unspecified Production-wide date, unless a future explicit multi-session ticket rule is introduced.

## Ticket Domain Rules

The detailed Ticket Blueprint remains the source of truth for pricing, reservation consistency, capacity and revenue rules.

Relevant existing documents include:

- `TicketPricingPolicy.md`
- `TicketConsistencyPolicy.md`
- `TicketRevenueConsistencyPolicy.md`
- `ReservationCapacityPolicy.md`
- `ReservationConsistencyPolicy.md`
- `Reservation.md`
- `Ticket.md`
- `CheckIn.md`
- `QRTicket.md`

Future implementation must align those rules to the newly confirmed hierarchy:

```text
Production
↓
PerformanceSession
↓
Ticket
↓
Reservation / IssuedTicket / CheckIn
```

## Module Package Boundary

Follow the real Rehearsal Module pattern established in Phase 3.

Expected package boundary:

```text
plugin/src/PerformanceTicket/
├─ PerformanceTicketModuleDescriptor
├─ PerformanceTicketModuleBootstrap
└─ PerformanceTicketInstaller
```

Existing DDD Domain/Application/Infrastructure/Presentation directories may remain layered as necessary, but the Module package must explicitly own:

- Module descriptor
- Module bootstrap
- Module installer
- PerformanceSession capability definitions
- Ticket capability definitions
- Module REST registration
- Module-owned database tables

## Expected Module Descriptor

The descriptor should declare:

- moduleId: `performance-ticket`
- module version
- required Core Contracts
- owned database tables
- required Core Module version (an internal compatibility marker, not a release dependency)

## Database Ownership

The Module must own its own tables.

Expected future ownership includes tables for:

- performance sessions
- ticket definitions / types / prices as required by the confirmed model
- reservations
- issued tickets when persistence requires separation
- check-ins

Exact table names are implementation design work and must be decided before implementation.

Core must not query these tables directly, and Rehearsal / Accounting must not query them directly.

Cross-module interaction must occur through contracts or application-level APIs.

## REST API Boundary

REST Controllers remain thin.

Expected flow:

```text
REST Controller
↓
Module UseCase / Application Service
↓
Module Repository
```

No business rules belong in REST Controllers.

Existing routes are not to be retroactively broken merely to enforce a module URL prefix.

## Testing Requirements

Before implementation is considered complete, add:

1. Module dependency-direction tests proving no direct import of Core repositories or Core Domain entities.
2. Module boundary tests proving no Performance & Ticket ↔ Rehearsal/Accounting concrete namespace dependencies.
3. Fake Contract isolation tests proving a real PerformanceSession/Ticket UseCase can run without Core repositories.
4. Bootstrap isolation tests proving the wired Controller → UseCase → Repository graph works with Fakes.
5. Database ownership tests.
6. API compatibility tests.
7. Production → PerformanceSession → Ticket lifecycle tests.
8. Reservation capacity and consistency tests.
9. Check-in and QR lifecycle tests when those features are implemented.

## Implementation Status

**Corrected 2026-09-16 (StageArt Implementation Gap Report audit) — the two paragraphs this replaces were stale and are factually wrong about the current codebase. Read this section, not the rest of this document, to find out what actually exists today.**

Ticket, Reservation, IssuedTicket, and Check-in are **fully implemented** — real Domain/Application/Infrastructure/REST/mobile-rn code, not a stub:

- `plugin/src/Domain/Performance`, `plugin/src/Application/Performance`, `plugin/src/Performance/` (module bootstrap + installer)
- `plugin/src/Domain/Ticket`, `plugin/src/Application/Ticket`, `plugin/src/Ticket/`
- `plugin/src/Domain/Reservation`, `plugin/src/Application/Reservation`, `plugin/src/Reservation/`
- `plugin/src/Domain/IssuedTicket`
- `plugin/src/Domain/CheckIn`, `plugin/src/Application/CheckIn`, `plugin/src/CheckIn/`
- REST controllers for all of the above, registered in `Presentation/Plugin.php`
- mobile-rn screens: `productions/[id]/{performances,tickets,checkin}.tsx`, `my-reservation.tsx`
- 44+ backend test files across this cluster (`plugin/tests/Domain|Application/{Performance,Ticket,Reservation,CheckIn}`)

Two concrete deviations from this document's own architecture, disclosed so a future reader doesn't "fix" working code back toward this doc's original vision without a deliberate decision to do so:

1. **Entity name is `Performance`, not `PerformanceSession`.** This document's "Confirmed Canonical Structure" names the concept `PerformanceSession`; the actual, shipped Domain Entity (and every layer built on it) is named `Performance`. Which name is authoritative between this doc and `docs/04-DomainModel/Performance.md`/`PerformanceSession.md` is itself unresolved — do not rename the working code to match this doc, and do not treat this doc's naming as the one to follow, without that decision being made explicitly first.
2. **Performance and Ticket are separate module packages**, not merged into a single `plugin/src/PerformanceTicket/` package as this document's "Module Package Boundary" section describes. The standalone "Performance & Ticket" WordPress-plugin-extraction vision described throughout the rest of this document (reusable outside StageArt, adapter-based dual hosting mode, etc.) remains unimplemented and its priority undecided — it is a real forward-looking architecture note, not dead, but it should not be read as "nothing exists" the way the two replaced paragraphs claimed. *(Update 2026-11-30: that WordPress-plugin-extraction vision is now decided as **not adopted** - see "Module Context" above. This 2026-09-16 correction is otherwise kept as written, as a historical record.)*

QR Ticket (`docs/04-DomainModel/QRTicket.md`) is the one piece of this document's scope that is genuinely unimplemented (confirmed: zero QR-ticket code anywhere) — Check-in today works via reservation-number/manual entry only.

The rest of this document (Core Contract usage, package boundary vision, testing requirements for the module boundary) is retained as a real architectural proposal for a possible future internal refactor — it was not implemented, but that's a deliberate scope decision each time, not an oversight, and this correction does not evaluate whether that future refactor is still wanted.

## Confirmed Architectural Decision

The StageArt Ticket capability is confirmed as a **Production-context Module** with the canonical hierarchy:

```text
Production
↓
PerformanceSession（公演回）
↓
Ticket
```

PerformanceSession is not split away from ticket management; both stay within the Performance & Ticket responsibility of the StageArt application. (An earlier version of this decision also named a future commercial WordPress **Performance & Ticket Plugin** built on this hierarchy; that product concept is not adopted under the current policy.)
