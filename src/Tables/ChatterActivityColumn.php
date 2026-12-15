<?php

declare(strict_types=1);

namespace Coolsam\Chatter\Tables;

use Coolsam\Chatter\Models\Activity;
use Filament\Tables\Columns\TextColumn;
use Illuminate\Database\Eloquent\Model;

class ChatterActivityColumn
{
    public static function make(string $name = 'chatter_activity'): TextColumn
    {
        return TextColumn::make($name)
            ->label(__('filament-chatter::chatter.actions.activity'))
            ->state(function (Model $record): ?string {
                $activity = Activity::nextOpenFor($record);

                if ($activity === null) {
                    return null;
                }

                return $activity->summary ?: $activity->type?->getLabel();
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
