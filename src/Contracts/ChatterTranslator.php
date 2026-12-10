<?php

declare(strict_types=1);

namespace FilamentChatter\Contracts;

interface ChatterTranslator
{
    public function translate(string $html, string $locale): string;
}
