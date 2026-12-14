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

## Features

- **Odoo-style chatter panel** beside Edit / View record pages
- **Message kinds**: External (email-style), Internal, Note, and Activity
- **Field tracking** with `track()`, BelongsTo labels via `trackRelation()`, and hasMany line tracking via `trackRelations()`
- **Followers & notifications** (database bell + mail), subtypes, mentions
- **Attachments** with download authorization aligned to record access
- **Emoji reactions** (via [`tangodev-it/filament-emoji-picker`](https://github.com/TangoDev-it/filament-emoji-picker))
- **Audit log** and **My activities** Filament pages
- **Install command** that wires panels, models, and resources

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

Run the installer (publishes config/migrations and registers the plugin on your panel providers):

```bash
php artisan filament-chatter:install
```

Alias: `php artisan chatter:install`.

Options:

| Flag | Purpose |
|------|---------|
| `--advanced` | Full wizard for mail/config, models, and resources |
| `--no-migrate` | Publish migrations without running them |
| `--skip-panels` | Do not edit panel providers |

On an existing app, the default path is short: publish, migrate, register the plugin. Use `--advanced` (or answer “Advanced setup” in the short wizard) to wire models and resources. You can also register manually:

Register the plugin on your Filament panel:

```php
use Coolsam\Chatter\ChatterPlugin;

public function panel(Panel $panel): Panel
{
    return $panel
        // ...
        ->plugin(ChatterPlugin::make());
}
```

Optional plugin configuration:

```php
ChatterPlugin::make()
    ->systemAuthor('System')
    ->mailDomain('mail.example.com')
    ->settingsNavigation() // Activity types, templates, aliases, blacklists, …
    ->internalUsing(fn ($user) => (bool) $user->is_internal)
    ->externalContact(\App\Models\Contact::class);
```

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

## Built-in pages

With the plugin registered you get:

- **My activities** — activities assigned to the current user
- **Audit log** — searchable chatter history across records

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
