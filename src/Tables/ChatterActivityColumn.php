<?php

declare(strict_types=1);

namespace FilamentChatter\Tables;

use Filament\Tables\Columns\TextColumn;
use FilamentChatter\Models\Activity;
use Illuminate\Database\Eloquent\Model;

class ChatterActivityColumn
{
    public static function make(string $name = 'chatter_activity'): TextColumn
    {
        return TextColumn::make($name)
            ->label('Activity')
            ->state(function (Model $record): ?string {
                $activity = Activity::nextOpenFor($record);

                if ($activity === null) {
                    return null;
                }

                return $activity->summary ?: $activity->type?->name;
            })
            ->icon(function (Model $record): ?string {
                return Activity::nextOpenFor($record)?->type?->icon;
            })
            ->color(function (Model $record): ?string {
                return match (Activity::nextOpenFor($record)?->displayState()) {
                    'overdue' => 'danger',
                    'today' => 'warning',
                    'planned' => 'success',
                    default => null,
                };
            })
            ->tooltip(function (Model $record): ?string {
                return Activity::nextOpenFor($record)?->due_at?->toDayDateTimeString();
            });
    }
}
