<?php

declare(strict_types=1);

namespace Coolsam\Chatter\Actions;

use Filament\Actions\Action;
use Illuminate\Database\Eloquent\Model;

class LaunchActivityPlanAction
{
    public static function make(string $plan): Action
    {
        return Action::make('launchChatterPlan'.ucfirst($plan))
            ->label(__('filament-chatter::chatter.actions.launch_plan', ['plan' => str_replace('_', ' ', $plan)]))
            ->action(function (Model $record) use ($plan): void {
                $record->chatter()->launchPlan($plan);
            });
    }
}
