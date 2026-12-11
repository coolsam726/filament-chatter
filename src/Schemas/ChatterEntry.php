<?php

declare(strict_types=1);

namespace Coolsam\Chatter\Schemas;

use Filament\Schemas\Components\Livewire;
use Coolsam\Chatter\Livewire\ChatterPanel;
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
