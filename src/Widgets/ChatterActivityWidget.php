<?php

declare(strict_types=1);

namespace FilamentChatter\Widgets;

use Filament\Widgets\Widget;
use FilamentChatter\Models\Activity;

class ChatterActivityWidget extends Widget
{
    protected static bool $isDiscovered = false;

    protected string $view = 'chatter::widgets.activities';

    protected int | string | array $columnSpan = 'full';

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
            ->orderBy('due_at')
            ->get();

        return [
            'late' => $activities->filter(fn (Activity $activity): bool => $activity->displayState() === 'overdue'),
            'today' => $activities->filter(fn (Activity $activity): bool => $activity->displayState() === 'today'),
            'future' => $activities->filter(fn (Activity $activity): bool => $activity->displayState() === 'planned'),
        ];
    }
}
