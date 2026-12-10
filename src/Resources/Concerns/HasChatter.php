<?php

declare(strict_types=1);

namespace FilamentChatter\Resources\Concerns;

use FilamentChatter\Chatter\Chatter;

trait HasChatter
{
    public static function chatter(Chatter $chatter): Chatter
    {
        return $chatter;
    }

    public static function getChatterConfiguration(): Chatter
    {
        return static::chatter(Chatter::make(static::getModel()));
    }
}
