<?php

declare(strict_types=1);

namespace FilamentChatter;

use Closure;
use Filament\Contracts\Plugin;
use Filament\Panel;
use Filament\Support\Assets\Css;
use Filament\View\PanelsRenderHook;
use FilamentChatter\Chatter\ChatterRegistry;
use FilamentChatter\Chatter\ChatterSettings;
use FilamentChatter\Filament\Pages\MyActivities;
use FilamentChatter\Filament\Resources\ActivityTypes\ActivityTypeResource;
use FilamentChatter\Filament\Resources\Aliases\AliasResource;
use FilamentChatter\Filament\Resources\Blacklists\BlacklistResource;
use FilamentChatter\Filament\Resources\CannedResponses\CannedResponseResource;
use FilamentChatter\Filament\Resources\Templates\TemplateResource;
use FilamentChatter\Widgets\ChatterActivityWidget;
use Filament\Support\Facades\FilamentView;

class ChatterPlugin implements Plugin
{
    public static function make(): static
    {
        return app(static::class);
    }

    public function getId(): string
    {
        return 'chatter';
    }

    public function systemAuthor(string $name): static
    {
        ChatterSettings::$systemAuthor = $name;

        return $this;
    }

    public function internalUsing(Closure $callback): static
    {
        ChatterSettings::$internalUsing = $callback;

        return $this;
    }

    public function mailDomain(string $domain): static
    {
        ChatterSettings::$mailDomain = $domain;

        return $this;
    }

    public function settingsNavigation(bool $show = true): static
    {
        ChatterSettings::$settingsNavigation = $show;

        return $this;
    }

    public function resolveChannelMentionsUsing(Closure $callback): static
    {
        ChatterSettings::$channelMentions = $callback;

        return $this;
    }

    /**
     * @param  class-string  $assistant
     */
    public function assistant(string $assistant): static
    {
        ChatterSettings::$assistant = $assistant;

        return $this;
    }

    /**
     * @param  class-string  $translator
     */
    public function translator(string $translator): static
    {
        ChatterSettings::$translator = $translator;

        return $this;
    }

    /**
     * @param  class-string  $channel
     */
    public function channel(string $channel): static
    {
        ChatterSettings::$channels[] = $channel;

        return $this;
    }

    /**
     * @param  class-string  $model
     * @param  array<int, string>  $columns
     */
    public function mentionable(string $alias, string $model, array $columns = ['name', 'email']): static
    {
        ChatterSettings::$mentionables[$alias] = [
            'model' => $model,
            'columns' => $columns,
        ];

        return $this;
    }

    public function externalContact(string $model, string $emailColumn = 'email', string $nameColumn = 'name'): static
    {
        ChatterSettings::$externalContactModel = $model;
        ChatterSettings::$externalContactEmail = $emailColumn;
        ChatterSettings::$externalContactName = $nameColumn;

        return $this;
    }

    public function resolveSenderUsing(Closure $callback): static
    {
        ChatterSettings::$resolveSender = $callback;

        return $this;
    }

    public function notificationActionsUsing(Closure $callback): static
    {
        ChatterSettings::$notificationActions = $callback;

        return $this;
    }

    public static function stylesheetPath(): string
    {
        return dirname(__DIR__).'/resources/css/chatter.css';
    }

    public static function stylesheetHref(): string
    {
        $path = static::stylesheetPath();
        $version = is_file($path) ? (string) filemtime($path) : '1';

        return route('filament-chatter.styles').'?v='.$version;
    }

    public function register(Panel $panel): void
    {
        // Filament copies Css assets into public/ only when `filament:assets` runs,
        // so a host keeps serving the previous file after this stylesheet changes.
        // The link reads the package file on each request instead.
        $panel->assets([
            Css::make('filament-chatter', static::stylesheetPath())
                ->html(fn (): string => '<link href="'.e(static::stylesheetHref()).'" rel="stylesheet" data-navigate-track />'),
        ], 'filamentchatter/filament-chatter');

        $userModel = config('auth.providers.users.model');

        if (is_string($userModel) && $userModel !== '') {
            $this->mentionable('user', $userModel);
        }

        if (ChatterSettings::$settingsNavigation) {
            $panel->resources([
                ActivityTypeResource::class,
                TemplateResource::class,
                CannedResponseResource::class,
                AliasResource::class,
                BlacklistResource::class,
            ]);
        }

        $panel
            ->pages([MyActivities::class])
            ->widgets([ChatterActivityWidget::class]);

        FilamentView::registerRenderHook(
            PanelsRenderHook::GLOBAL_SEARCH_AFTER,
            fn (): string => view('chatter::hooks.activities')->render(),
        );
    }

    public function boot(Panel $panel): void
    {
        ChatterRegistry::discover($panel);
    }
}
