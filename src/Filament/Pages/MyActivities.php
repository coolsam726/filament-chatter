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
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class MyActivities extends Page implements HasTable
{
    use InteractsWithTable;

    protected static bool $isDiscovered = false;

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentCheck;

    protected static ?int $navigationSort = 10;

    protected string $view = 'chatter::pages.my-activities';

    public static function getNavigationGroup(): string|\UnitEnum|null
    {
        return __('filament-chatter::chatter.navigation.group');
    }

    public static function getNavigationLabel(): string
    {
        return __('filament-chatter::chatter.navigation.my_activities');
    }

    public function getTitle(): string|Htmlable
    {
        return __('filament-chatter::chatter.navigation.my_activities');
    }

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
                TextColumn::make('summary')->label(__('filament-chatter::chatter.fields.title')),
                TextColumn::make('type.name')
                    ->label(__('filament-chatter::chatter.fields.type'))
                    ->formatStateUsing(fn (?string $state, Activity $record): string => $record->type?->getLabel() ?? (string) $state),
                TextColumn::make('status')->badge(),
                TextColumn::make('due_at')->dateTime()->sortable(),
                TextColumn::make('subject_type')->label(__('filament-chatter::chatter.fields.record')),
            ])
            ->filters([
                SelectFilter::make('due')
                    ->options([
                        'tomorrow' => __('filament-chatter::chatter.filters.tomorrow'),
                        'week' => __('filament-chatter::chatter.filters.this_week'),
                        'month' => __('filament-chatter::chatter.filters.this_month'),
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
                    ->label(__('filament-chatter::chatter.actions.mark_done'))
                    ->icon(Heroicon::OutlinedCheckCircle)
                    ->color('success')
                    ->visible(fn (Activity $record): bool => ! in_array($record->status, ['done', 'cancelled'], true))
                    ->action(function (Activity $record): void {
                        $this->assertAssignee($record);
                        app(ChatterService::class)->completeActivity($record);
                        Notification::make()->title(__('filament-chatter::chatter.notifications.activity_marked_done'))->success()->send();
                    }),
                Action::make('rescheduleToday')
                    ->label(__('filament-chatter::chatter.actions.today'))
                    ->icon(Heroicon::OutlinedCalendarDays)
                    ->visible(fn (Activity $record): bool => ! in_array($record->status, ['done', 'cancelled'], true))
                    ->action(function (Activity $record): void {
                        $this->assertAssignee($record);
                        app(ChatterService::class)->rescheduleActivity($record, 'today');
                        Notification::make()->title(__('filament-chatter::chatter.notifications.rescheduled_to_today'))->success()->send();
                    }),
                Action::make('rescheduleTomorrow')
                    ->label(__('filament-chatter::chatter.actions.tomorrow'))
                    ->visible(fn (Activity $record): bool => ! in_array($record->status, ['done', 'cancelled'], true))
                    ->action(function (Activity $record): void {
                        $this->assertAssignee($record);
                        app(ChatterService::class)->rescheduleActivity($record, 'tomorrow');
                        Notification::make()->title(__('filament-chatter::chatter.notifications.rescheduled_to_tomorrow'))->success()->send();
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
