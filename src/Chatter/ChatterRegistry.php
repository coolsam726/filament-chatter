<?php

declare(strict_types=1);

namespace Coolsam\Chatter\Chatter;

use Coolsam\Chatter\Resources\Concerns\HasChatter;
use Coolsam\Chatter\Services\RelatedTracker;
use Filament\Facades\Filament;
use Filament\Panel;
use Illuminate\Database\Eloquent\Model;

class ChatterRegistry
{
    /**
     * @var array<class-string<Model>, Chatter>
     */
    protected static array $configurations = [];

    /**
     * @var array<class-string<Model>, class-string>
     */
    protected static array $resources = [];

    /**
     * @param  class-string<Model>  $model
     * @param  class-string  $resource
     */
    public static function register(string $model, Chatter $configuration, ?string $resource = null): void
    {
        self::$configurations[$model] = $configuration;

        if ($resource !== null) {
            self::$resources[$model] = $resource;
        }

        if ($configuration->related !== []) {
            app(RelatedTracker::class)->sync($configuration);
        }
    }

    public static function discover(Panel $panel): void
    {
        foreach ($panel->getResources() as $resource) {
            if (! in_array(HasChatter::class, class_uses_recursive($resource), true)) {
                continue;
            }

            /** @var class-string<Model> $model */
            $model = $resource::getModel();

            self::register($model, $resource::getChatterConfiguration(), $resource);
        }
    }

    public static function discoverInstalledPanels(): void
    {
        // @codeCoverageIgnoreStart
        // Filament is a hard dependency; this guard is for non-Filament hosts only.
        if (! class_exists(Filament::class)) {
            return;
        }
        // @codeCoverageIgnoreEnd

        foreach (Filament::getPanels() as $panel) {
            self::discover($panel);
        }
    }

    /**
     * @param  class-string<Model>|Model  $model
     */
    public static function has(Model|string $model): bool
    {
        $class = $model instanceof Model ? $model::class : $model;

        return isset(self::$configurations[$class]);
    }

    /**
     * @param  class-string<Model>|Model  $model
     */
    public static function get(Model|string $model): ?Chatter
    {
        $class = $model instanceof Model ? $model::class : $model;

        return self::$configurations[$class] ?? null;
    }

    /**
     * @param  class-string<Model>|Model  $model
     * @return class-string|null
     */
    public static function resource(Model|string $model): ?string
    {
        $class = $model instanceof Model ? $model::class : $model;

        return self::$resources[$class] ?? null;
    }

    /**
     * @return array<class-string<Model>, Chatter>
     */
    public static function all(): array
    {
        return self::$configurations;
    }

    public static function flush(): void
    {
        self::$configurations = [];
        self::$resources = [];
    }
}
