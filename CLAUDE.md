# CLAUDE.md

This file provides guidance to Claude Code when working in this repository.

## Project

StageArt is an **independent application**. It owns its own API, database, authentication, Web client, mobile client and Background Worker.

WordPress is **not** a required runtime. The current PHP backend under `plugin/` still runs on WordPress; those WordPress dependencies are an implementation fact of the current backend and are migration targets, not design requirements. Do not design new features that assume StageArt is, or will be distributed as, a WordPress plugin. See `docs/10-Architecture/SystemBoundary.md` and `docs/architecture/CoreModuleArchitecture.md` §12 (Standalone Application Runtime Boundary).

Domain Modules (Rehearsal, Accounting, Performance / Ticket, Reservation, CheckIn, Settlement, Questionnaire, ...) are internal functional units of this one application, connected to the internal Core Module through Core Contracts. They are not separately sold or distributed products.

### StageArtCore is a separate project

StageArtCore is a separate WordPress plugin project. It is **not** part of this repository and **not** a StageArt dependency, module, backend or runtime.

- Do not access, modify, reference or reuse StageArtCore code or design during StageArt work, and do not shape StageArt to fit it.
- `plugin/src/Core/` is StageArt's internal **Core Module** (its adapters are the **Core Adapters**). Call it "Core Module", never "StageArt Core" or "StageArt Core Plugin", which read like the other project.
- Code comments prefixed "StageArt Core/Module Architecture [Phase N]" are historical labels for the internal Core Module work; see the terminology note in `docs/architecture/CoreModuleArchitecture.md`.

## Structure

- `plugin/` — current PHP backend (DDD layers; WordPress-hosted today, migration target for the standalone runtime)
  - `plugin/stageart.php` — current WordPress entry point
  - `plugin/src/Domain/` — domain layer
  - `plugin/src/Application/` — application layer
  - `plugin/src/Infrastructure/` — infrastructure layer (includes the current WordPress-specific persistence)
  - `plugin/src/Presentation/` — presentation layer (REST controllers, current admin pages)
  - `plugin/src/Core/` — internal Core Module (Core Contracts, Core Adapters, Module registry)
  - `plugin/src/{Rehearsal,Accounting,Performance,Ticket,Reservation,CheckIn,Settlement,Questionnaire,MemberPerformanceSummary}/` — Domain Module bootstraps / installers / module-owned code
  - `plugin/assets/` — currently only `fonts/` (Noto Sans JP, used for PDF output)
  - `plugin/scripts/` — one-off operational scripts (seeding, legacy data migration)
  - `plugin/tests/` — PHPUnit tests: `Domain/`, `Application/`, `Core/`, `Rehearsal/`, `Accounting/`, plus `Infrastructure/` and `Presentation/` tests that run against WordPress stubs / fakes in `tests/Support/` (no real WordPress install needed)
  - `plugin/templates/` and `plugin/languages/` do not currently exist
- `mobile-rn/` — the active client: Expo / React Native app for Web and mobile (has its own `CLAUDE.md` / `AGENTS.md`)
- `mobile/` — legacy Flutter scaffold; not the active client, kept as an archive candidate (see `mobile/README.md`). Do not add features here.
- `docs/` — project documentation (the Blueprint; design Single Source of Truth)

## Brand identity (important)

Before changing StageArt's visual presentation, read:

- `docs/03-BrandIdentity.md`
- `docs/03-StartupExperience.md` when changing app startup or splash behavior

Canonical source assets are:

- `docs/assets/brand/stageart-icon.svg` — selected beige circular S+A icon
- `docs/assets/brand/stageart-logo.svg` — canonical icon + StageArt wordmark lockup

Do not redesign the primary logo independently per screen. Reuse these canonical assets and preserve the brand direction of **blackout black + warm stage illumination**.

For active startup implementation, the confirmed sequence is **Blackout → warm stage light → beige circular S+A icon → StageArt wordmark → app**. The earlier red curtain-opening animation and star-trail / S-drawing presentation are not the active design.