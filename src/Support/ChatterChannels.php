<?php

declare(strict_types=1);

namespace FilamentChatter\Support;

use Illuminate\Database\Eloquent\Model;

class ChatterChannels
{
    public static function name(Model $record): string
    {
        return 'chatter.'.self::key($record);
    }

    public static function key(Model $record): string
    {
        return rtrim(strtr(base64_encode($record->getMorphClass().'|'.$record->getKey()), '+/', '-_'), '=');
    }

    /**
     * @return array{0: class-string<Model>, 1: string}|null
     */
    public static function decode(string $key): ?array
    {
        $decoded = base64_decode(strtr($key, '-_', '+/'), true);

        if (! is_string($decoded) || ! str_contains($decoded, '|')) {
            return null;
        }

        [$type, $id] = explode('|', $decoded, 2);

        if (! class_exists($type) || ! is_subclass_of($type, Model::class)) {
            return null;
        }

        return [$type, $id];
    }

    public static function broadcastingEnabled(): bool
    {
        $default = config('broadcasting.default');

        return filled($default) && ! in_array($default, ['null', 'log'], true);
    }
}
