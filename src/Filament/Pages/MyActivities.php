<?php

declare(strict_types=1);

namespace Coolsam\Chatter\Filament\Pages;

use Coolsam\Chatter\Models\Activity;
use Coolsam\Chatter\Services\ChatterService;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class MyActivities extends Page implements HasTable
{
    use InteractsWithTable;

    protected static bool $isDiscovered = false;

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentCheck;

    protected static string|\UnitEnum|null $navigationGroup = 'Chatter';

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
            ->recordActions([
                Action::make('complete')
                    ->label('Mark done')
                    ->icon(Heroicon::OutlinedCheckCircle)
                    ->color('success')
                    ->visible(fn (Activity $record): bool => ! in_array($record->status, ['done', 'cancelled'], true))
                    ->action(function (Activity $record): void {
                        $this->assertAssignee($record);
                        app(ChatterService::class)->completeActivity($record);
                        Notification::make()->title('Activity marked done')->success()->send();
                    }),
                Action::make('rescheduleToday')
                    ->label('Today')
                    ->icon(Heroicon::OutlinedCalendarDays)
                    ->visible(fn (Activity $record): bool => ! in_array($record->status, ['done', 'cancelled'], true))
                    ->action(function (Activity $record): void {
                        $this->assertAssignee($record);
                        app(ChatterService::class)->rescheduleActivity($record, 'today');
                        Notification::make()->title('Rescheduled to today')->success()->send();
                    }),
                Action::make('rescheduleTomorrow')
                    ->label('Tomorrow')
                    ->visible(fn (Activity $record): bool => ! in_array($record->status, ['done', 'cancelled'], true))
                    ->action(function (Activity $record): void {
                        $this->assertAssignee($record);
                        app(ChatterService::class)->rescheduleActivity($record, 'tomorrow');
                        Notification::make()->title('Rescheduled to tomorrow')->success()->send();
                    }),
            ])
            ->defaultSort('due_at');
    }

    protected function assertAssignee(Activity $activity): void
    {
        $user = auth()->user();
        abort_unless($user instanceof Model, 403);
        abort_unless(
            $activity->assignee_type === $user->getMorphClass()
            && (string) $activity->assignee_id === (string) $user->getKey(),
            403,
        );
    }
}
