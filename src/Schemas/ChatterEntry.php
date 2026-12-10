<?php

declare(strict_types=1);

namespace FilamentChatter\Schemas;

use Filament\Schemas\Components\Livewire;
use FilamentChatter\Livewire\ChatterPanel;
use Illuminate\Database\Eloquent\Model;

class ChatterEntry
{
    public static function make(): Livewire
    {
        return Livewire::make(ChatterPanel::class)
            ->data(fn (?Model $record): array => [
                'subjectType' => $record?->getMorphClass() ?? '',
                'subjectId' => $record?->getKey() ?? 0,
                'portal' => false,
            ]);
    }
}
