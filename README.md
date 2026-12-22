# Filament Chatter

Odoo-style chatter for [Filament](https://filamentphp.com) v5: messages, internal notes, activities, followers, field tracking, related-line tracking, attachments, reactions, and an audit log on any record.

[![CI](https://img.shields.io/github/actions/workflow/status/coolsam726/filament-chatter/tests.yml?branch=main&label=CI&style=for-the-badge&logo=github)](https://github.com/coolsam726/filament-chatter/actions/workflows/tests.yml)
[![Coverage](https://img.shields.io/badge/coverage-100%25-brightgreen?style=for-the-badge)](https://github.com/coolsam726/filament-chatter/actions/workflows/tests.yml)
[![Filament](https://img.shields.io/badge/Filament-5.x-fdae4b?style=for-the-badge)](https://filamentphp.com)
[![Packagist Downloads](https://img.shields.io/packagist/dt/coolsam/filament-chatter?style=for-the-badge&logo=packagist&logoColor=white)](https://packagist.org/packages/coolsam/filament-chatter)
[![PHP Version](https://img.shields.io/badge/PHP-8.3%2B-777BB4?style=for-the-badge&logo=php&logoColor=white)](https://www.php.net)
[![License](https://img.shields.io/github/license/coolsam726/filament-chatter?style=for-the-badge)](LICENSE.md)
[![Latest Version on Packagist](https://img.shields.io/packagist/v/coolsam/filament-chatter?style=for-the-badge&logo=packagist&logoColor=white)](https://packagist.org/packages/coolsam/filament-chatter)

![Filament Chatter](./docs/images/filament-2560x1440.jpg)

## Contents

- [Overview](#overview)
- [Features](#features)
- [Requirements](#requirements)
- [Installation](#installation)
- [Usage](#usage)
- [Side pane](#side-pane)
- [Tracking](#tracking)
- [Authorization](#authorization)
- [Configuration](#configuration)
- [Translations](#translations)
- [Built-in pages](#built-in-pages)
- [Security](#security)
- [Testing](#testing)
- [License](#license)

## Overview

Filament Chatter adds a sticky **chatter panel** to Filament resource Edit and View pages. The thread behaves like Odoo’s chatter: external messages, internal discussion, notes, scheduled activities, followers, and automatic posts when tracked fields change.

The panel supports **light and dark** Filament themes, **rich-text** composition (mentions, attachments, emoji reactions), and optional **inbound email** so replies land on the correct record.

| Light | Dark |
|-------|------|
| ![Chatter on a Filament record page (light)](./docs/images/chatter-record-light.jpg) | ![Chatter on a Filament record page (dark)](./docs/images/chatter-record-dark.jpg) |

## Features

- **Odoo-style chatter panel** beside Edit / View record pages
- **Side pane modes**: the same resizable column can show the timeline or host-provided content such as a document preview
- **Message kinds**: External (email-style), Internal, Note, and Activity
- **Field tracking** with `track()`, BelongsTo labels via `trackRelation()`, and hasMany line tracking via `trackRelations()`
- **Followers & notifications** (database bell + mail), subtypes, mentions
- **Attachments** with download authorization aligned to record access
- **Emoji reactions** (via [`tangodev-it/filament-emoji-picker`](https://github.com/TangoDev-it/filament-emoji-picker))
- **Audit log** and **My activities** Filament pages
- **Install command** with a short default path for existing apps

## Requirements

| Package | Version |
|---------|---------|
| PHP | 8.3+ |
| Filament | 5.x |
| Laravel | 11.x – 13.x (via Filament / Testbench) |

The emoji picker package is a hard Composer dependency — installing Filament Chatter pulls it in automatically.

## Installation

```bash
composer require coolsam/filament-chatter
```

### Quick install (existing Filament app)

The default installer publishes config and migrations, runs migrations, and registers `ChatterPlugin` on your panel providers:

```bash
php artisan filament-chatter:install
```

Alias: `php artisan chatter:install`.

| Flag | Purpose |
|------|---------|
| `--advanced` | Full wizard for mail/config, models, and resources |
| `--no-migrate` | Publish migrations without running them |
| `--skip-panels` | Do not edit panel providers |

Non-interactive installs use the same short path: `php artisan filament-chatter:install -n`.

### Manual registration

You can register the plugin yourself after publish/migrate:

```php
use Coolsam\Chatter\ChatterPlugin;

public function panel(Panel $panel): Panel
{
    return $panel
        // ...
        ->plugin(ChatterPlugin::make());
}
```

### Plugin options

```php
ChatterPlugin::make()
    ->systemAuthor('System')
    ->mailDomain('mail.example.com')
    ->settingsNavigation() // Activity types, templates, aliases, blacklists, …
    ->internalUsing(fn ($user) => (bool) $user->is_internal)
    ->externalContact(\App\Models\Contact::class);
```

Use `filament-chatter:install --advanced` if you want the installer to wire `chatter()` methods, model traits, mentionables, and mail settings interactively.

## Usage

### Model

```php
use Coolsam\Chatter\Models\Concerns\InteractsWithChatter;
use Illuminate\Database\Eloquent\Model;

class Invoice extends Model
{
    use InteractsWithChatter;
}
```

`InteractsWithChatter` boots create/update observers for this model’s own field tracking. Related hasMany lines are configured on the **parent** resource via `trackRelations()` — child models do not need the trait for that.

### Resource

```php
use Coolsam\Chatter\Chatter\Chatter;
use Coolsam\Chatter\Resources\Concerns\HasChatter;
use Filament\Resources\Resource;

class InvoiceResource extends Resource
{
    use HasChatter;

    public static function chatter(Chatter $chatter): Chatter
    {
        return $chatter
            ->track(['name', 'status', 'total'])
            ->trackMoney('total', 'currency')
            ->trackRelation('customer_id', 'name')
            ->trackRelations([
                'lines' => [
                    'fields' => ['description', 'qty', 'price'],
                    'title' => 'description',
                    'label' => 'Invoice line',
                ],
            ])
            ->messages()
            ->notes()
            ->followers()
            ->activities()
            ->attachments();
    }
}
```

### Record pages

Extend the package pages, or use the trait on your own Edit / View pages:

```php
use Coolsam\Chatter\Resources\Pages\ChatterEditRecord;
use Coolsam\Chatter\Resources\Pages\ChatterViewRecord;

class EditInvoice extends ChatterEditRecord
{
    protected static string $resource = InvoiceResource::class;
}

class ViewInvoice extends ChatterViewRecord
{
    protected static string $resource = InvoiceResource::class;
}
```

Or:

```php
use Coolsam\Chatter\Resources\Pages\HasChatterPanel;
use Filament\Resources\Pages\EditRecord;

class EditInvoice extends EditRecord
{
    use HasChatterPanel;
}
```

## Side pane

The right column is a side pane. By default it shows the chatter timeline. A record page can also supply other content, such as a document preview, and the user can switch between Activity and Preview. The split stays resizable, and the width is stored in `localStorage`.

```php
use Illuminate\Contracts\View\View;

public function sidePanePreview(): View|string|null
{
    return view('invoices.preview', [
        'invoice' => $this->getRecord(),
    ]);
}
```

Call `$this->showSidePanePreview()` from a page action to open that content. The chatter panel stays mounted while Preview is visible, so switching back keeps the thread.

When a form shell owns the record page, include `chatter::components.resizer` and `chatter::components.side-pane` in that layout instead of `chatter::pages.record`.

Edit pages keep the form and the sticky chatter panel side by side:

![Edit record with chatter panel](./docs/images/edit-with-chatter.jpg)

### Messages

External (email-style) and Internal composers send rich-text posts to followers, with optional attachments:

![External message modal](./docs/images/external-message.jpg)

### Notes

Use **Note** for internal discussion that stays on the record timeline:

![Log a note](./docs/images/log-note.jpg)

### Activities

Schedule to-dos, calls, meetings, and similar work items with a due date and assignee:

![Schedule Activity](./docs/images/schedule-activity.jpg)

### Followers

Manage who receives chatter notifications for the record:

![Followers panel](./docs/images/followers.jpg)

### Portal (front-office)

Embed the same thread outside the panel:

```blade
<x-chatter::portal :record="$invoice" />
```

You can also embed via `Coolsam\Chatter\Schemas\ChatterEntry::make()` in a Filament schema.

### Live updates (Laravel Echo)

When broadcasting is enabled (`BROADCAST_CONNECTION` is not `null` / `log`), the panel listens on the record’s private channel and refreshes after posts. Configure Echo / Reverb / Pusher in the host app as usual — the package only emits `ChatterUpdated` when broadcasting is on.

### Host extensions

Ship your own classes and bind them on the plugin:

| Binding | Contract | Purpose |
|---------|----------|---------|
| `->assistant(MyAssistant::class)` | `Coolsam\Chatter\Contracts\ChatterAssistant` | Draft / summarize helpers in the composer |
| `->translator(MyTranslator::class)` | `Coolsam\Chatter\Contracts\ChatterTranslator` | Translate message HTML |
| `->channel(MySmsChannel::class)` | `Coolsam\Chatter\Contracts\ChatterChannel` | Extra outbound kinds (SMS / WhatsApp, etc.) |

The plugin ships database notifications and mail only; channel drivers are host-provided.

## Tracking

| API | Purpose |
|-----|---------|
| `track(['status', 'total'])` | Log attribute changes on the record |
| `trackMoney('total', 'currency')` | Format money using a currency attribute |
| `trackRelation('customer_id', 'name')` | BelongsTo / FK changes shown with the related title |
| `trackRelations([...])` | Log related hasMany create/update/delete onto the parent timeline |

Tracked updates land on the record timeline as system messages (old → new values):

![Field tracking on the chatter timeline](./docs/images/field-tracking.jpg)

Invoice lines example:

```php
return $chatter->trackRelations([
    'lines' => ['description', 'qty', 'price'],
    // or with options:
    'lines' => [
        'fields' => ['description', 'qty', 'price'],
        'title' => 'description',
        'label' => 'Invoice line',
    ],
]);
```

## Authorization

Chatter mirrors Filament’s authorization behaviour (including non-strict policies):

| Check | Behaviour |
|-------|-----------|
| `canView` | Optional `viewChatter` policy method, else Filament-aligned `view` |
| `canPost` | Optional `postChatter` policy method, else `postAbility` (default `update`) |
| Notes / internal | Requires an internal user (`is_internal` or `internalUsing`) |
| Followers | Optional `manageChatterFollowers`, else `update` |

Use `->postAbility('view')` (or another ability) when posting should not require update permission.

## Configuration

Publishable file: `config/chatter.php`.

| Key | Purpose |
|-----|---------|
| `rate_limit` | Posts per user per minute (system tracking is not limited) |
| `immediate_threshold` | Mail batch size before queueing |
| `force_queue` | Always queue chatter mail |
| `mail_domain` | Inbound / reply domain (`CHATTER_MAIL_DOMAIN`) |
| `inbound_token` | Token for the inbound email webhook (`CHATTER_INBOUND_TOKEN`) |
| `system_author` | Display name for system messages |

Related-line tracking is **not** configured here — use `trackRelations()` on the resource `chatter()` method.

## Translations

UI strings use the `filament-chatter` translator namespace (for example `__('filament-chatter::chatter.actions.mark_done')`). The package ships PHP files under `resources/lang/{locale}/chatter.php` for the same locales Filament v5 provides.

Host apps pick the active locale as usual (`app()->setLocale()`, user/panel locale, etc.). To override package copy in your app:

```bash
php artisan vendor:publish --tag=filament-chatter-translations
```

That publishes files to `lang/vendor/filament-chatter/`.

Built-in activity type **keys** (`todo`, `email`, `call`, `meeting`, `upload`) resolve labels from lang files via `ActivityType::getLabel()`. Custom activity types (and seed/DB `name` values) stay as stored data unless you add matching `activity_types.{key}` entries after publishing translations. Follower subtype names and other host-seeded labels remain data.

## Built-in pages

With the plugin registered you get:

- **My activities** — activities assigned to the current user
- **Audit log** — searchable chatter history across records

| My activities | Audit log |
|---------------|-----------|
| ![My activities](./docs/images/my-activities.jpg) | ![Audit log](./docs/images/audit-log.jpg) |

Settings resources (activity types, templates, canned responses, aliases, blacklists) appear when `settingsNavigation()` is enabled.

## Security

Please report vulnerabilities privately. See [SECURITY.md](SECURITY.md).

## Testing

```bash
composer lint      # Pint (style)
composer analyse   # Larastan / PHPStan (level 5)
composer test
# or with coverage (needs pcov/xdebug):
composer test-coverage
```

## License

MIT. See [LICENSE.md](LICENSE.md).
