<?php

declare(strict_types=1);

namespace Coolsam\Chatter\Filament\Pages;

use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Coolsam\Chatter\Models\Activity;
use Illuminate\Database\Eloquent\Builder;

class MyActivities extends Page implements HasTable
{
    use InteractsWithTable;

    protected static bool $isDiscovered = false;

    protected static string | \BackedEnum | null $navigationIcon = Heroicon::OutlinedClipboardDocumentCheck;

    protected static string | \UnitEnum | null $navigationGroup = 'Chatter';

    protected static ?int $navigationSort = 10;

    protected static ?string $navigationLabel = 'My activities';

    protected string $view = 'chatter::pages.my-activities';

    public function table(Table $table): Table
    {
        return $table
            ->query(fn (): Builder => Activity::query()
                ->when(auth()->user(), function (Builder $query, $user): void {
                    $query->where('assignee_type', $user->getMorphClass())
                        ->where('assignee_id', $user->getKey());
                })
                ->with('type'))
            ->columns([
                TextColumn::make('summary')->label('Title'),
                TextColumn::make('type.name')->label('Type'),
                TextColumn::make('status')->badge(),
                TextColumn::make('due_at')->dateTime()->sortable(),
                TextColumn::make('subject_type')->label('Record'),
            ])
            ->filters([
                SelectFilter::make('due')
                    ->options([
                        'tomorrow' => 'Tomorrow',
                        'week' => 'This week',
                        'month' => 'This month',
                    ])
                    ->query(function (Builder $query, array $data): void {
                        $value = $data['value'] ?? null;

                        if ($value === 'tomorrow') {
                            $query->whereDate('due_at', now()->addDay()->toDateString());
                        } elseif ($value === 'week') {
                            $query->whereBetween('due_at', [now()->startOfWeek(), now()->endOfWeek()]);
                        } elseif ($value === 'month') {
                            $query->whereBetween('due_at', [now()->startOfMonth(), now()->endOfMonth()]);
                        }
                    }),
            ])
            ->defaultSort('due_at');
    }
}
