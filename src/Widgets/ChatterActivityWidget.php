<?php

declare(strict_types=1);

namespace Coolsam\Chatter\Widgets;

use Coolsam\Chatter\Models\Activity;
use Coolsam\Chatter\Services\ChatterService;
use Filament\Notifications\Notification;
use Filament\Widgets\Widget;
use Illuminate\Database\Eloquent\Model;

class ChatterActivityWidget extends Widget
{
    protected static bool $isDiscovered = false;

    protected string $view = 'chatter::widgets.activities';

    protected int|string|array $columnSpan = 'full';

    protected function getViewData(): array
    {
        $user = auth()->user();

        if ($user === null) {
            return ['late' => collect(), 'today' => collect(), 'future' => collect()];
        }

        $activities = Activity::query()
            ->open()
            ->where('assignee_type', $user->getMorphClass())
            ->where('assignee_id', $user->getKey())
            ->with('type')
            ->orderBy('due_at')
            ->get();

        return [
            'late' => $activities->filter(fn (Activity $activity): bool => $activity->displayState() === 'overdue'),
            'today' => $activities->filter(fn (Activity $activity): bool => $activity->displayState() === 'today'),
            'future' => $activities->filter(fn (Activity $activity): bool => $activity->displayState() === 'planned'),
        ];
    }

    public function complete(int $activityId): void
    {
        $activity = $this->ownedOpenActivity($activityId);
        app(ChatterService::class)->completeActivity($activity);
        Notification::make()->title(__('filament-chatter::chatter.notifications.activity_marked_done'))->success()->send();
    }

    public function reschedule(int $activityId, string $due): void
    {
        $activity = $this->ownedOpenActivity($activityId);
        app(ChatterService::class)->rescheduleActivity($activity, $due);
        Notification::make()->title(__('filament-chatter::chatter.notifications.activity_rescheduled'))->success()->send();
    }

    protected function ownedOpenActivity(int $activityId): Activity
    {
        $user = auth()->user();
        abort_unless($user instanceof Model, 403);

        $activity = Activity::query()->findOrFail($activityId);
        abort_unless(
            $activity->assignee_type === $user->getMorphClass()
            && (string) $activity->assignee_id === (string) $user->getKey(),
            403,
        );
        abort_unless(! in_array($activity->status, ['done', 'cancelled'], true), 403);

        return $activity;
    }
}
