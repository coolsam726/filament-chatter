<?php

declare(strict_types=1);

namespace Coolsam\Chatter\Tables;

use Filament\Actions\BulkAction;
use Filament\Forms\Components\Select;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

class ManageFollowersBulkAction
{
    public static function make(): BulkAction
    {
        return BulkAction::make('manageChatterFollowers')
            ->label(__('filament-chatter::chatter.actions.followers'))
            ->schema([
                Select::make('operation')
                    ->options([
                        'add' => __('filament-chatter::chatter.bulk.add'),
                        'remove' => __('filament-chatter::chatter.bulk.remove'),
                    ])
                    ->required(),
                Select::make('user_id')
                    ->label(__('filament-chatter::chatter.fields.user'))
                    ->options(function (): array {
                        $model = config('auth.providers.users.model');

                        if (! is_string($model) || ! class_exists($model)) {
                            return [];
                        }

                        return $model::query()->orderBy('name')->pluck('name', 'id')->all();
                    })
                    ->required(),
            ])
            ->action(function (Collection $records, array $data): void {
                $model = config('auth.providers.users.model');

                if (! is_string($model) || ! class_exists($model)) {
                    return;
                }

                $user = $model::query()->find($data['user_id'] ?? null);

                if (! $user instanceof Model) {
                    return;
                }

                foreach ($records as $record) {
                    if (! method_exists($record, 'chatter')) {
                        continue;
                    }

                    if (($data['operation'] ?? 'add') === 'remove') {
                        $record->chatter()->unsubscribe($user);
                    } else {
                        $record->chatter()->subscribe($user);
                    }
                }
            });
    }
}
