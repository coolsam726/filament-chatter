# Filament Chatter — current-state handoff

**Date:** 14 Dec 2026  
**Path:** `/home/smaosa/Projects/filament-chatter` (WSL Debian)  
**Package:** `coolsam/filament-chatter`  
**Namespace:** `Coolsam\Chatter`  
**Remote:** https://github.com/coolsam726/filament-chatter  
**Branch:** `main` @ `71871fd` (clean, matches `origin/main`)  
**Release:** `v1.0.0` tagged on GitHub  

Do not recreate the package. Prefer continuing from this tree under WSL (`php`, `composer`, and `git` are the Debian ones).

---

## One-line status

Released Odoo-style Filament v5 chatter plugin: panel UX, tracking (including related lines), followers/mail, activities, attachments, reactions, install command, audit log, CI with 100% `src/` line coverage on PHP 8.3–8.5. Working tree is clean on `main`.

---

## Packaging & identity

| Item | Value |
|------|--------|
| Composer name | `coolsam/filament-chatter` |
| PSR-4 | `Coolsam\Chatter\` → `src/` |
| Provider | `Coolsam\Chatter\ChatterServiceProvider` |
| Plugin id | `chatter` |
| License | MIT |
| Author | Sam Maosa |
| Hard dep | `tangodev-it/filament-emoji-picker` ^3.0 |
| Filament | ^5.0 |
| PHP | ^8.3 |

Original plan-era names (`filamentchatter/filament-chatter`, `FilamentChatter\`) were renamed under Coolsam packaging in PR #1.

---

## Git / PR history

All listed PRs are **merged** into `main`:

1. `#1` Odoo-style chatter: Coolsam packaging, Filament actions, panel UX  
2. `#2` Prep for release — CI and documentation  
3. `#3` Fix CI coverage segfault; enforce 100% line coverage of `src/`  
4. `#4` Add PHP 8.5 to the PHPUnit matrix  
5. `#5` Run Pint and PHPStan on PHP 8.3–8.5  
6. `#6` Run Coverage across PHP 8.3–8.5  

Local leftover branches still exist (`ci/coverage-php-8.5`, `ci/php-8.5-matrix`, `ci/pint-phpstan-php-8.5`, `feature/chatter-filament-actions`, `fix/ci-coverage`, `release/polish`). Safe to delete locally/remotely once confirmed unused; they are not ahead of `main` in meaningful product work.

No open PRs at handoff time.

---

## Quality gates

CI workflow: `.github/workflows/tests.yml`

- **Pint** · PHP 8.3 / 8.4 / 8.5  
- **PHPStan** (Larastan) · same matrix · `composer analyse`  
- **PHPUnit** · same matrix · `--no-coverage`  
- **Coverage** · same matrix · `pcov` + `bin/assert-coverage.php` requires **100% line coverage of `src/`**

Local last run (PHP 8.4.21, WSL):

```
OK, but there were issues!
Tests: 81, Assertions: 1112, Warnings: 3, Deprecations: 3
```

Scripts:

```bash
composer lint
composer analyse
composer test
composer test-coverage   # needs pcov/xdebug
```

### Known test noise (non-failing)

From `Coolsam\Chatter\Tests\Unit\InstallationGapsTest::test_installer_failure_and_edge_paths`:

1. **Warnings (3):** intentional unreadable paths under `/tmp/...` produce `file_get_contents` / `file_put_contents` permission warnings in `ApplicationScanner` / `Installer`.  
2. **Deprecations (3):** tests assign dynamic `$writeEnvironment` on `InstallationRequest` (PHP 8.4 dynamic-property deprecation). Prefer a real property or reflection if you want a clean run.

These do not fail the suite.

---

## What shipped (product)

### Host integration

- Register: `$panel->plugin(ChatterPlugin::make())`  
- Model: `Coolsam\Chatter\Models\Concerns\InteractsWithChatter`  
- Resource: `Coolsam\Chatter\Resources\Concerns\HasChatter` + `chatter(Chatter $chatter): Chatter`  
- Pages: `ChatterEditRecord` / `ChatterViewRecord` or trait `HasChatterPanel`  
- Embed: `ChatterEntry::make()` or `<x-chatter::portal :record="$model" />`  
- Installer: `php artisan filament-chatter:install` (alias `chatter:install`) — publishes config/migrations and can wire panels, models, resources  

Plugin knobs: `systemAuthor`, `mailDomain`, `settingsNavigation`, `internalUsing`, `externalContact`, mentionables, channel/assistant/translator bindings, `#` channel-mention hook.

Registry fills from installed Filament panels on `App::booted`; observers rediscover if the static registry is empty so queue workers still track.

### Thread & panel

Sticky `lg` 12-col layout (form/relations 8, chatter 4). Composer on top, activities, files, thread newest-first. Styles via published/served `fc-` CSS (`resources/css/chatter.css` + stylesheet controller) so host Tailwind scans do not strip utilities.

Message kinds in use: external/email-style, internal, note, activity/system tracking. Filament actions drive much of the panel UX (`Livewire\Concerns\HasChatterActions`). Emoji reactions via Filament emoji picker.

### Tracking

- `track([...])`, `trackMoney()`, `trackRelation()` for BelongsTo/FK titles  
- `trackRelations([...])` for hasMany line create/update/delete onto the **parent** timeline (`Services\RelatedTracker`) — child models do not need the trait for that  
- One write → one system message + many tracking rows; record display name stored on the message  
- Sensitive / hidden attributes skipped  
- Context pauses: `withoutChatterTracking`, `withoutChatterSubscription`, `withoutChatter`  

### Followers & notifications

Subtype subscriptions (seeded Discussions / Note / Activities), auto-subscribe opt-ins, suggested recipients, database bell + mail fan-out, blacklist, bounce recording. Mentions notify even on internal notes. Small mail batches send sync; large/`force_queue` queue explicitly (`ChatterMessageMail` is not `ShouldQueue` itself).

### Activities & files

Activity types/plans, schedule / complete / reschedule / cancel, My Activities page, topbar hook, `ChatterActivityColumn`, followers bulk action. Attachments with policy-checked download/preview, primary flag.

### Mail gateway

Full composer (To/Cc/subject/templates/schedule/canned), inbound MIME ingest, aliases (`HasChatterAlias`), blacklist, reply routing via message-id / `reply+uuid@domain`.

### Extra pages / settings

- **My activities**  
- **Audit log** (searchable history across records)  
- Settings resources when `settingsNavigation()`: activity types, templates, canned responses, aliases, blacklists  

### Extension points (host-provided)

`ChatterAssistant`, `ChatterTranslator`, `ChatterChannel` (sms/whatsapp kinds exist; plugin ships database + mail only).

---

## Layout of the tree

```
src/                  Coolsam\Chatter (84 PHP files)
  Chatter/            Config object, registry, thread API, settings, context
  Services/           Orchestrator, authorizer, notifications, related tracker, sanitizer, inbound, link previews
  Livewire/           ChatterPanel + HasChatterActions
  Installation/       Installer, scanner, prompter, PHP source rewriting
  Filament/           MyActivities, AuditLog, settings resources
  Models/ + Concerns/ Persistence + InteractsWithChatter / HasChatterAlias
  Resources/Pages/    HasChatterPanel, ChatterEdit/ViewRecord
  Console/            install, send-scheduled, ingest-email
  Http/Controllers/   attachments, email actions, inbound, stylesheet
database/migrations/  messages, followers, activities, files, mail
resources/            views, css, lang
tests/                Feature + Unit (81 tests); heavy coverage-gap suites for 100% gate
bin/assert-coverage.php
.github/workflows/tests.yml
workbench/            minimal panel provider for Testbench
```

Docs already in-repo: `README.md`, `CONTRIBUTING.md`, `SECURITY.md`, `LICENSE.md`.

---

## How to continue

1. Work in WSL: `cd /home/smaosa/Projects/filament-chatter` (this workspace).  
2. Stay on `main` unless starting a feature branch.  
3. Keep the coverage gate green — new `src/` lines need tests (many existing gap-closure tests under `tests/Feature/CoverageGaps*.php` and `tests/Unit/*`).  
4. Prefer `composer lint && composer analyse && composer test` before opening a PR.  
5. Packagist listing exists for `coolsam/filament-chatter`; confirm the published `v1.0.0` matches the GitHub tag if you cut a follow-up release.

### Sensible next work (if picking up cold)

- Clean `InstallationGapsTest` warnings/deprecations for a fully quiet PHPUnit run.  
- Delete stale merged remote branches.  
- Wire a live Codecov (or similar) badge; README notes the 100% badge is static until then.  
- Browser/manual pass in a real Filament host app (package has Testbench + workbench provider, not a full demo app).  
- Optional: Packagist / docs polish, portal/Echo demos, host channel drivers.

---

## Decisions to keep intact

- Resource is the switch; model trait is storage/observers only.  
- Own tables (not Spatie activity log). Morph types use `string(100)`; global subtype `subject_type` is `''`.  
- Customers are not auto-subscribed; `subscribeOnCreate` / `subscribeUsers` are opt-in.  
- Internal subtypes do not notify followers (mentions/explicit recipients still do).  
- Portal posts require view ability before `authorize: false` post.  
- Related hasMany tracking is configured on the **parent** resource via `trackRelations()`, not on child models.  
- Do not drop the 100% `src/` coverage assert without an explicit product decision.

---

## Quick verify

```bash
cd /home/smaosa/Projects/filament-chatter
git status -sb          # expect: ## main...origin/main
composer test           # expect: 81 tests OK (warnings/deprecations as above)
```
