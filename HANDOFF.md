# Filament Chatter handoff

This package is `filamentchatter/filament-chatter` at `/home/smaosa/Projects/filament-chatter`. It was built from the Windows copy and moved here on 9 Dec 2026. The Windows folder `C:\Users\smaosa\Projects\filament-chatter` was removed. There are no git commits yet; everything is untracked on `master`.

Continue in this WSL tree. Do not recreate the package, and do not edit the plan file at `C:\Users\smaosa\.cursor\plans\filament_chatter_plugin_fe8f1602.plan.md`.

## Status

The plan’s six phases are implemented: package and registry, record panel, followers and notifications, activities and files, mail gateway, portal and realtime hooks.

`vendor/bin/phpunit` last passed here: **14 tests, 41 assertions**. Run it from this directory inside WSL. PHP, Composer, and git are the Debian ones (`/usr/bin/php` 8.4, Composer 2.8, git 2.47), not Windows.

## How a host app turns it on

```php
$panel->plugin(ChatterPlugin::make());
```

The model uses `FilamentChatter\Models\Concerns\InteractsWithChatter`. The resource uses `FilamentChatter\Resources\Concerns\HasChatter` and returns a configured `Chatter` from `chatter()`. Record pages extend `ChatterEditRecord` / `ChatterViewRecord` or use `HasChatterPanel`. `ChatterEntry::make()` embeds the same panel. The portal component is `<x-chatter::portal :record="$record" />`.

The registry is filled from installed panels on `App::booted`, and the observer rediscovers panels if the static registry is empty, so queue workers still write tracking rows.

## What the tests cover

`tests/Feature/ChatterTest.php` with Orchestra Testbench:

- Notes are hidden from non-internal users; mention markup survives sanitizing.
- An `@` mention on a note notifies that contact by mail and does not notify other followers.
- One write of two tracked fields stores one system message and two tracking rows, with the record label stored on the message.
- A public subtype notifies only followers subscribed to that subtype.
- Completing an activity keeps the row and posts an Activities message.
- Attachment download follows the record `view` ability.
- Flushing the registry and then updating the model still tracks.
- An inbound reply subscribes the external sender.
- An alias whose target model differs from the pinned parent creates the child record.
- Private link-preview hosts are skipped; a public host stores the page title.
- A blacklisted address is marked failed and is not mailed.
- Editing a message does not notify again.
- `withoutChatterTracking()` skips the tracking message.
- The Livewire panel renders the thread.

## Decisions already made

- Own tables, not a third-party activity log. Morph type columns are `string(100)`. Global subtype `subject_type` is `''`.
- Message kinds: `comment`, `note`, `system`, `email`, `sms`, `whatsapp`. The plugin ships database and mail only. SMS, WhatsApp, translate, and AI are optional bindings.
- Internal subtypes do not notify followers. Explicit recipients and mentions still do. Users default to the Filament database bell; contacts with an email default to mail.
- Customers are not auto-subscribed. `subscribeOnCreate()` and `subscribeUsers()` are opt-in. `suggestRecipients()` is suggestion only.
- `ChatterMessageMail` does not implement `ShouldQueue`. Small batches use `Mail::send()`; the queue path is explicit (`force_queue` or at least 50 recipients).
- `InboundEmailHandler` does not take `ChatterService` in its constructor.
- An alias pinned to a parent whose `target_subject_type` is a different model creates that child. The same type posts onto the pinned record.
- Tracking skips `password`, tokens, secrets, and the model’s hidden attributes.
- `ChatterServiceProvider` applies `chatter.system_author` only while the static author is still `System`, so a plugin `systemAuthor()` set during panel registration is kept.
- Portal `send()` checks `canView` before posting.

## Layout

Sticky 12-column grid at `lg`: form and relations span 8, chatter spans 4. Below `lg` they stack. Styles are `fc-` classes in `resources/css/chatter.css`, registered as a Filament CSS asset, because Tailwind utilities in the plugin view are stripped by the host theme scan.

## Left unfinished

- No commits and no remote.
- `composer.lock` is gitignored; it exists locally.
- `workbench/app/Providers/WorkbenchPanelProvider.php` and `testbench.yaml` exist. There is no full workbench app beyond that panel provider.
- Settings resources (activity types, templates, canned responses, aliases, blacklist) register because `ChatterSettings::$settingsNavigation` defaults to true.
- The panel, mail, and portal views are functional and covered by one Livewire render test, not by a browser pass. There is no running host app in this package.
