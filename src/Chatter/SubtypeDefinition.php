<?php

declare(strict_types=1);

namespace Coolsam\Chatter\Chatter;

use Closure;

class SubtypeDefinition
{
    public function __construct(
        public string $key,
        public string $name,
        public bool $default = false,
        public bool $internal = false,
        public ?Closure $when = null,
        public int $sequence = 0,
        public bool $hidden = false,
        public ?string $description = null,
        public ?string $parentKey = null,
        public ?string $relationField = null,
    ) {}
}
