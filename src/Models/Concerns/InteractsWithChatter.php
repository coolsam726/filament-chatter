<?php

declare(strict_types=1);

namespace FilamentChatter\Models\Concerns;

use FilamentChatter\Chatter\ChatterContext;
use FilamentChatter\Chatter\ChatterThread;
use FilamentChatter\Services\ChatterService;
use Illuminate\Database\Eloquent\Model;

trait InteractsWithChatter
{
    public static function bootInteractsWithChatter(): void
    {
        static::created(function (Model $model): void {
            app(ChatterService::class)->handleCreated($model);
        });

        static::updated(function (Model $model): void {
            app(ChatterService::class)->handleUpdated($model);
        });
    }

    public function chatter(): ChatterThread
    {
        return app(ChatterThread::class, ['record' => $this]);
    }

    /**
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    public static function withoutChatterTracking(callable $callback): mixed
    {
        return ChatterContext::withoutTracking($callback);
    }

    /**
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    public static function withoutChatterSubscription(callable $callback): mixed
    {
        return ChatterContext::withoutSubscription($callback);
    }

    /**
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    public static function withoutChatter(callable $callback): mixed
    {
        return ChatterContext::withoutAll($callback);
    }
}
