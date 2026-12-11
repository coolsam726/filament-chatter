<?php

declare(strict_types=1);

namespace Coolsam\Chatter\Contracts;

interface ChatterTranslator
{
    public function translate(string $html, string $locale): string;
}
