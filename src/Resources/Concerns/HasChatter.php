<?php

declare(strict_types=1);

namespace Coolsam\Chatter\Resources\Concerns;

use Coolsam\Chatter\Chatter\Chatter;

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
