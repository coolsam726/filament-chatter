<?php

declare(strict_types=1);

namespace FilamentChatter\Models\Concerns;

use FilamentChatter\Models\Alias;
use Illuminate\Database\Eloquent\Model;

trait HasChatterAlias
{
    public static function bootHasChatterAlias(): void
    {
        static::created(function (Model $model): void {
            if (! method_exists($model, 'chatterAliasLocalPart') || ! method_exists($model, 'chatterAliasTargetModel')) {
                return;
            }

            $local = $model->chatterAliasLocalPart();

            if (! is_string($local) || $local === '') {
                return;
            }

            $owner = auth()->user();

            Alias::query()->updateOrCreate(
                ['local_part' => $local],
                [
                    'subject_type' => $model->getMorphClass(),
                    'subject_id' => $model->getKey(),
                    'target_subject_type' => $model->chatterAliasTargetModel(),
                    'alias_defaults' => method_exists($model, 'chatterAliasDefaults') ? $model->chatterAliasDefaults() : [],
                    'policy' => method_exists($model, 'chatterAliasPolicy') ? $model->chatterAliasPolicy() : 'everyone',
                    'owner_type' => $owner instanceof Model ? $owner->getMorphClass() : null,
                    'owner_id' => $owner instanceof Model ? $owner->getKey() : null,
                ],
            );
        });
    }
}
