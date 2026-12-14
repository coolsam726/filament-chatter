# Filament Chatter — current-state handoff

**Date:** 14 Dec 2026  
**Path:** `/home/smaosa/filament-plugins/filament-chatter`  
**Package:** `coolsam/filament-chatter`  
**Namespace:** `Coolsam\Chatter`  
**Remote:** https://github.com/coolsam726/filament-chatter  
**Branch:** see git (`chore/handoff-followups` while open, then `main`)  
**Release:** `v1.0.0` on Packagist + GitHub tag  

Do not recreate the package. Prefer continuing from this tree (`php`, `composer`, and `git` on the host).

---

## One-line status

Released Odoo-style Filament v5 chatter plugin with panel UX, tracking (including related lines), followers/mail, activities, attachments, reactions, install command, audit log, and CI (Pint / PHPStan / PHPUnit / 100% `src/` coverage) on PHP 8.3–8.5. Codecov upload is wired on the PHP 8.4 Coverage job; add `CODECOV_TOKEN` for authenticated uploads. Handoff follow-ups: quiet installer gap tests, stale branch cleanup, README extension/Echo docs, workbench smoke test + host checklist.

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

---

## Git / PR history

Merged into `main`:

1. `#1` Odoo-style chatter: Coolsam packaging, Filament actions, panel UX  
2. `#2` Prep for release — CI and documentation  
3. `#3` Fix CI coverage segfault; enforce 100% line coverage of `src/`  
4. `#4` Add PHP 8.5 to the PHPUnit matrix  
5. `#5` Run Pint and PHPStan on PHP 8.3–8.5  
6. `#6` Run Coverage across PHP 8.3–8.5  
7. `#7` Current-state handoff document  

Follow-up PR on this branch: quiet `InstallationGapsTest`, Codecov upload + badge, workbench smoke, docs polish, delete stale remote branches.

---

## Quality gates

CI workflow: `.github/workflows/tests.yml`

- **Pint** · PHP 8.3 / 8.4 / 8.5  
- **PHPStan** (Larastan) · same matrix · `composer analyse`  
- **PHPUnit** · same matrix · `--no-coverage`  
- **Coverage** · same matrix · `pcov` + `bin/assert-coverage.php` requires **100% line coverage of `src/`**  
- **Codecov** · upload from Coverage · PHP 8.4 only (`CODECOV_TOKEN` secret; `fail_ci_if_error: false` until token is set)

Scripts:

```bash
composer lint
composer analyse
composer test
composer test-coverage   # needs pcov/xdebug
```

Installer FS helpers silence permission failures (`@file_get_contents` / `@file_put_contents`). Do not reintroduce dynamic `writeEnvironment` on `InstallationRequest` — env writes follow `mailDomain` / inbound token fields.

---

## What shipped (product)

### Host integration

- Register: `$panel->plugin(ChatterPlugin::make())`  
- Model: `Coolsam\Chatter\Models\Concerns\InteractsWithChatter`  
- Resource: `Coolsam\Chatter\Resources\Concerns\HasChatter` + `chatter(Chatter $chatter): Chatter`  
- Pages: `ChatterEditRecord` / `ChatterViewRecord` or trait `HasChatterPanel`  
- Embed: `ChatterEntry::make()` or `<x-chatter::portal :record="$model" />`  
- Installer: `php artisan filament-chatter:install` (alias `chatter:install`)

Plugin knobs: `systemAuthor`, `mailDomain`, `settingsNavigation`, `internalUsing`, `externalContact`, mentionables, `assistant` / `translator` / `channel`, `#` channel-mention hook.

### Tracking / followers / activities / mail

Unchanged from prior handoff: `track` / `trackMoney` / `trackRelation` / `trackRelations`, subtypes + mail fan-out, activities, attachments, inbound MIME, audit log, settings resources.

### Extension points (host-provided)

`ChatterAssistant`, `ChatterTranslator`, `ChatterChannel` (documented in README). Live Echo refresh when broadcasting is enabled.

---

## Layout of the tree

```
src/                  Coolsam\Chatter
database/migrations/
resources/            views, css, lang
tests/                Feature + Unit (incl. WorkbenchPanelTest)
bin/assert-coverage.php
.github/workflows/tests.yml
workbench/            minimal panel provider for Testbench
```

Docs: `README.md`, `CONTRIBUTING.md` (host verification checklist), `SECURITY.md`, `LICENSE.md`, this file.

---

## How to continue

1. Stay on a feature branch; open PRs into `main`.  
2. Keep the coverage gate green.  
3. `composer lint && composer analyse && composer test` before opening a PR.  
4. After merging Codecov wiring: install the Codecov GitHub app for `coolsam726/filament-chatter`, add `CODECOV_TOKEN`, confirm the badge turns green on the next Coverage run.  
5. Full browser pass still needs a real Filament host (see CONTRIBUTING). Package CI covers workbench panel registration.

### Still optional

- Packagist / release notes for a patch after this follow-up if you cut `v1.0.1`.  
- Deeper host channel drivers (SMS / WhatsApp) beyond the documented contract.  
- First-party demo app (out of scope for the library repo unless product asks for it).

---

## Decisions to keep intact

- Resource is the switch; model trait is storage/observers only.  
- Own tables (not Spatie activity log). Morph types use `string(100)`; global subtype `subject_type` is `''`.  
- Customers are not auto-subscribed; `subscribeOnCreate` / `subscribeUsers` are opt-in.  
- Internal subtypes do not notify followers (mentions/explicit recipients still do).  
- Portal posts require view ability before `authorize: false` post.  
- Related hasMany tracking is configured on the **parent** resource via `trackRelations()`.  
- Do not drop the 100% `src/` coverage assert without an explicit product decision.

---

## Quick verify

```bash
cd /home/smaosa/filament-plugins/filament-chatter
git status -sb
composer test
```
