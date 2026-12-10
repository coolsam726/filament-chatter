<?php

declare(strict_types=1);

namespace FilamentChatter\Chatter;

class ChatterContext
{
    /**
     * @var array<int, array{tracking: bool, subscription: bool, logging: bool}>
     */
    protected static array $stack = [];

    public static function allowsTracking(): bool
    {
        return self::current()['tracking'];
    }

    public static function allowsSubscription(): bool
    {
        return self::current()['subscription'];
    }

    public static function allowsLogging(): bool
    {
        return self::current()['logging'];
    }

    public static function isPaused(): bool
    {
        $current = self::current();

        return ! $current['tracking'] && ! $current['subscription'] && ! $current['logging'];
    }

    /**
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    public static function withoutTracking(callable $callback): mixed
    {
        return self::push(['tracking' => false], $callback);
    }

    /**
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    public static function withoutSubscription(callable $callback): mixed
    {
        return self::push(['subscription' => false], $callback);
    }

    /**
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    public static function withoutAll(callable $callback): mixed
    {
        return self::push([
            'tracking' => false,
            'subscription' => false,
            'logging' => false,
        ], $callback);
    }

    /**
     * @param  array{tracking?: bool, subscription?: bool, logging?: bool}  $overrides
     * @param  callable(): mixed  $callback
     */
    protected static function push(array $overrides, callable $callback): mixed
    {
        self::$stack[] = array_merge(self::current(), $overrides);

        try {
            return $callback();
        } finally {
            array_pop(self::$stack);
        }
    }

    /**
     * @return array{tracking: bool, subscription: bool, logging: bool}
     */
    protected static function current(): array
    {
        return self::$stack[array_key_last(self::$stack)] ?? [
            'tracking' => true,
            'subscription' => true,
            'logging' => true,
        ];
    }
}
