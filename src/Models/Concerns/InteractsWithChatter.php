<?php

declare(strict_types=1);

namespace Coolsam\Chatter\Models\Concerns;

use Coolsam\Chatter\Chatter\ChatterContext;
use Coolsam\Chatter\Chatter\ChatterThread;
use Coolsam\Chatter\Services\ChatterService;
use Illuminate\Database\Eloquent\Model;

/**
 * Boots create / update observers that write this model's own chatter
 * tracking (logCreated, track(), trackRelation() FK labels, etc.).
 *
 * Related hasMany lines are tracked from the *parent* Chatter config via
 * trackRelations() — child models do not need this trait for that.
 */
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
