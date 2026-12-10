<?php

declare(strict_types=1);

namespace FilamentChatter;

use Filament\Facades\Filament;
use FilamentChatter\Chatter\ChatterRegistry;
use FilamentChatter\Chatter\ChatterSettings;
use FilamentChatter\Console\IngestEmailCommand;
use FilamentChatter\Console\PostScheduledMessagesCommand;
use FilamentChatter\Livewire\ChatterPanel;
use FilamentChatter\Services\ChatterAuthorizer;
use FilamentChatter\Support\ChatterChannels;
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
            ->hasMigrations()
            ->hasCommands([
                PostScheduledMessagesCommand::class,
                IngestEmailCommand::class,
            ]);
    }

    public function packageBooted(): void
    {
        if (ChatterSettings::$systemAuthor === 'System') {
            ChatterSettings::$systemAuthor = (string) config('chatter.system_author', 'System');
        }

        ChatterSettings::$mailDomain = ChatterSettings::$mailDomain ?: config('chatter.mail_domain');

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
            if (! class_exists(Filament::class)) {
                return;
            }

            ChatterRegistry::discoverInstalledPanels();
        });
    }
}
