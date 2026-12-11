<?php

declare(strict_types=1);

namespace Coolsam\Chatter;

use Coolsam\Chatter\Chatter\ChatterRegistry;
use Coolsam\Chatter\Chatter\ChatterSettings;
use Coolsam\Chatter\Console\IngestEmailCommand;
use Coolsam\Chatter\Console\InstallCommand;
use Coolsam\Chatter\Console\PostScheduledMessagesCommand;
use Coolsam\Chatter\Livewire\ChatterPanel;
use Coolsam\Chatter\Services\ChatterAuthorizer;
use Coolsam\Chatter\Services\RelatedTracker;
use Coolsam\Chatter\Support\ChatterChannels;
use Filament\Facades\Filament;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\Route;
use Livewire\Livewire;
use Spatie\LaravelPackageTools\Package;
use Spatie\LaravelPackageTools\PackageServiceProvider;

class ChatterServiceProvider extends PackageServiceProvider
{
    public function configurePackage(Package $package): void
    {
        $package
            ->name('filament-chatter')
            ->hasConfigFile('chatter')
            ->hasViews('chatter')
            ->hasTranslations()
            ->discoversMigrations()
            ->hasCommands([
                InstallCommand::class,
                PostScheduledMessagesCommand::class,
                IngestEmailCommand::class,
            ]);
    }

    public function packageRegistered(): void
    {
        $this->app->singleton(RelatedTracker::class);
    }

    public function packageBooted(): void
    {
        if (ChatterSettings::$systemAuthor === 'System') {
            ChatterSettings::$systemAuthor = (string) config('chatter.system_author', 'System');
        }

        ChatterSettings::$mailDomain = ChatterSettings::$mailDomain ?: config('chatter.mail_domain');

        // Prepend so filament-actions::action-modal uses teleport="body", escaping
        // .fi-layout overflow-x-clip (layout box starts below the topbar).
        $this->callAfterResolving('view', function ($view): void {
            $view->prependNamespace(
                'filament-actions',
                dirname(__DIR__).'/resources/views/filament-actions',
            );
        });

        Livewire::component('filament-chatter.panel', ChatterPanel::class);

        Broadcast::channel('chatter.{key}', function (Authenticatable $user, string $key): bool {
            $decoded = ChatterChannels::decode($key);

            if ($decoded === null) {
                return false;
            }

            [$type, $id] = $decoded;
            $record = $type::query()->find($id);

            return $record instanceof Model
                && app(ChatterAuthorizer::class)->canView($user, $record);
        });

        Route::middleware('web')->group(__DIR__.'/../routes/web.php');

        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $schedule->command('chatter:send-scheduled')->everyMinute();
        });

        $this->app->booted(function (): void {
            // @codeCoverageIgnoreStart
            // Filament is a hard dependency; this guard is for non-Filament hosts only.
            if (! class_exists(Filament::class)) {
                return;
            }
            // @codeCoverageIgnoreEnd

            ChatterRegistry::discoverInstalledPanels();
        });
    }
}
