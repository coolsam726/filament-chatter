<?php

declare(strict_types=1);

namespace Coolsam\Chatter\Tests\Unit;

use Coolsam\Chatter\Models\ActivityType;
use Coolsam\Chatter\Tests\TestCase;
use Illuminate\Support\Facades\File;

class TranslationsTest extends TestCase
{
    public function test_translator_namespace_resolves_english_keys(): void
    {
        $this->assertSame('Chatter', __('filament-chatter::chatter.navigation.group'));
        $this->assertSame('My activities', __('filament-chatter::chatter.navigation.my_activities'));
        $this->assertSame('Mark done', __('filament-chatter::chatter.actions.mark_done'));
        $this->assertSame('Followers', __('filament-chatter::chatter.actions.followers'));
        $this->assertSame('Audit log', __('filament-chatter::chatter.navigation.audit_log'));
        $this->assertSame('Launch Demo plan', __('filament-chatter::chatter.actions.launch_plan', ['plan' => 'Demo plan']));
        $this->assertTrue(trans()->has('filament-chatter::chatter.activity_types.todo'));
    }

    public function test_german_locale_resolves_nested_keys(): void
    {
        $this->app->setLocale('de');

        $this->assertSame('Meine Aktivitäten', __('filament-chatter::chatter.navigation.my_activities'));
        $this->assertSame('Als erledigt markieren', __('filament-chatter::chatter.actions.mark_done'));
        $this->assertSame('Follower', __('filament-chatter::chatter.actions.followers'));
    }

    public function test_arabic_and_japanese_spot_checks(): void
    {
        $this->app->setLocale('ar');
        $this->assertSame('أنشطتي', __('filament-chatter::chatter.navigation.my_activities'));
        $this->assertSame('تعيين كمكتمل', __('filament-chatter::chatter.actions.mark_done'));

        $this->app->setLocale('ja');
        $this->assertSame('自分のアクティビティ', __('filament-chatter::chatter.navigation.my_activities'));
        $this->assertSame('完了にする', __('filament-chatter::chatter.actions.mark_done'));
    }

    public function test_all_filament_locales_have_translation_files(): void
    {
        $packageRoot = dirname(__DIR__, 2);
        $filamentLocales = collect(File::directories("{$packageRoot}/vendor/filament/filament/resources/lang"))
            ->map(fn (string $path): string => basename($path))
            ->sort()
            ->values()
            ->all();

        $this->assertNotEmpty($filamentLocales);

        foreach ($filamentLocales as $locale) {
            $path = "{$packageRoot}/resources/lang/{$locale}/chatter.php";
            $this->assertFileExists($path, "Missing translation file for locale [{$locale}]");

            /** @var array<string, mixed> $translations */
            $translations = require $path;
            $this->assertIsArray($translations);
            $this->assertArrayHasKey('navigation', $translations);
            $this->assertArrayHasKey('actions', $translations);
            $this->assertArrayHasKey('activity_types', $translations);
        }
    }

    public function test_activity_type_label_uses_translations_for_known_keys(): void
    {
        $type = ActivityType::query()->where('key', 'todo')->first();
        $this->assertNotNull($type);

        $this->assertSame('To-do', $type->getLabel());

        $this->app->setLocale('fr');
        $this->assertSame('À faire', $type->getLabel());
    }

    public function test_activity_type_label_falls_back_to_name_when_no_translation_key(): void
    {
        $type = new ActivityType(['key' => 'uncustomized_type_key', 'name' => 'Legacy label']);

        $this->assertFalse(trans()->has('filament-chatter::chatter.activity_types.uncustomized_type_key'));
        $this->assertSame('Legacy label', $type->getLabel());
    }

    public function test_translations_are_publishable(): void
    {
        $this->artisan('vendor:publish', [
            '--tag' => 'filament-chatter-translations',
            '--force' => true,
        ])->assertSuccessful();

        $this->assertFileExists(lang_path('vendor/filament-chatter/en/chatter.php'));
    }
}
