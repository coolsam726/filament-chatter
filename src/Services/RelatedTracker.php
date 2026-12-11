<?php

declare(strict_types=1);

namespace Coolsam\Chatter\Services;

use Coolsam\Chatter\Chatter\Chatter;
use Coolsam\Chatter\Chatter\ChatterRegistry;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasOneOrMany;
use Illuminate\Database\Eloquent\Relations\MorphOneOrMany;
use Illuminate\Database\Eloquent\Relations\Relation;

/**
 * Registers Eloquent listeners for related models configured via
 * Chatter::trackRelations(), and posts create/update/delete system
 * messages onto the parent record's chatter timeline.
 */
class RelatedTracker
{
    /**
     * Related model classes that already have listeners on this app instance.
     * Kept as instance state (singleton) so Testbench rebuilds re-bind cleanly.
     *
     * @var array<class-string<Model>, true>
     */
    protected array $listening = [];

    /**
     * Soft-delete then force-delete can fire deleted more than once for some
     * paths; only log the first per subject key for this app instance.
     *
     * @var array<string, true>
     */
    protected array $loggedDeletes = [];

    public function __construct(
        protected ChatterService $chatter,
    ) {}

    /**
     * Ensure the related model for each trackRelations() entry has listeners.
     * Safe to call on every registry discover; listeners are attached once
     * per application instance.
     */
    public function sync(Chatter $configuration): void
    {
        foreach ($configuration->related as $relation => $options) {
            $relatedClass = $this->relatedClass($configuration->model, $relation);

            if ($relatedClass === null) {
                continue;
            }

            $this->listen($relatedClass);
        }
    }

    /**
     * @param  class-string<Model>  $relatedClass
     */
    protected function listen(string $relatedClass): void
    {
        if (isset($this->listening[$relatedClass])) {
            return;
        }

        $this->listening[$relatedClass] = true;

        $relatedClass::created(function (Model $model): void {
            app(static::class)->handleCreated($model);
        });

        $relatedClass::updated(function (Model $model): void {
            app(static::class)->handleUpdated($model);
        });

        // SoftDeletes soft-delete and hard delete both fire `deleted`.
        // forceDeleted is SoftDeletes-only and is redundant with that for logging.
        $relatedClass::deleted(function (Model $model): void {
            app(static::class)->handleDeleted($model);
        });
    }

    public function handleCreated(Model $child): void
    {
        foreach ($this->matches($child) as $match) {
            $this->chatter->logRelatedChange(
                $match['parent'],
                $match['relation'],
                $match['options'],
                'added',
                $child,
                $this->allFieldChanges($child, $match['options']['fields'], forDelete: false),
            );
        }
    }

    public function handleUpdated(Model $child): void
    {
        foreach ($this->matches($child) as $match) {
            $changes = $this->changedFieldChanges($child, $match['options']['fields']);

            if ($changes === []) {
                continue;
            }

            $this->chatter->logRelatedChange(
                $match['parent'],
                $match['relation'],
                $match['options'],
                'updated',
                $child,
                $changes,
            );
        }
    }

    public function handleDeleted(Model $child): void
    {
        $deleteKey = $child->getMorphClass().':'.(string) $child->getKey();

        if (isset($this->loggedDeletes[$deleteKey])) {
            return;
        }

        $matches = $this->matches($child);

        if ($matches === []) {
            return;
        }

        $this->loggedDeletes[$deleteKey] = true;

        foreach ($matches as $match) {
            $this->chatter->logRelatedChange(
                $match['parent'],
                $match['relation'],
                $match['options'],
                'deleted',
                $child,
                $this->allFieldChanges($child, $match['options']['fields'], forDelete: true),
            );
        }
    }

    /**
     * @return list<array{parent: Model, relation: string, options: array{fields: array<int, string>, title: ?string, label: ?string}}>
     */
    protected function matches(Model $child): array
    {
        if (! ChatterRegistry::all()) {
            ChatterRegistry::discoverInstalledPanels();
        }

        $matches = [];

        foreach (ChatterRegistry::all() as $parentClass => $configuration) {
            if ($configuration->related === []) {
                continue;
            }

            foreach ($configuration->related as $relation => $options) {
                $parent = $this->resolveParent($child, $parentClass, $relation);

                if ($parent === null) {
                    continue;
                }

                $matches[] = [
                    'parent' => $parent,
                    'relation' => $relation,
                    'options' => $options,
                ];
            }
        }

        return $matches;
    }

    /**
     * @param  class-string<Model>  $parentClass
     */
    protected function resolveParent(Model $child, string $parentClass, string $relation): ?Model
    {
        if (! class_exists($parentClass) || ! method_exists($parentClass, $relation)) {
            return null;
        }

        /** @var Model $probe */
        $probe = new $parentClass;
        $relationInstance = $probe->{$relation}();

        if (! $relationInstance instanceof Relation) {
            return null;
        }

        // BelongsToMany membership changes are not tracked here.
        if ($relationInstance instanceof BelongsToMany) {
            return null;
        }

        if ($relationInstance->getRelated()::class !== $child::class) {
            return null;
        }

        if (! $relationInstance instanceof HasOneOrMany) {
            return null;
        }

        $foreignKey = $relationInstance->getForeignKeyName();
        $parentId = $child->getAttribute($foreignKey);

        if ($parentId === null || $parentId === '') {
            return null;
        }

        if ($relationInstance instanceof MorphOneOrMany) {
            $morphType = $relationInstance->getMorphType();
            $childMorph = $child->getAttribute($morphType);
            $expected = $probe->getMorphClass();

            if ($childMorph !== $expected && $childMorph !== $parentClass) {
                return null;
            }
        }

        $parent = $parentClass::query()->find($parentId);

        return $parent instanceof Model ? $parent : null;
    }

    /**
     * @param  class-string<Model>  $parentClass
     * @return class-string<Model>|null
     */
    protected function relatedClass(string $parentClass, string $relation): ?string
    {
        if (! class_exists($parentClass) || ! method_exists($parentClass, $relation)) {
            return null;
        }

        /** @var Model $probe */
        $probe = new $parentClass;
        $relationInstance = $probe->{$relation}();

        if (! $relationInstance instanceof Relation || $relationInstance instanceof BelongsToMany) {
            return null;
        }

        return $relationInstance->getRelated()::class;
    }

    /**
     * @param  array<int, string>  $fields
     * @return list<array{field: string, label: string, value_type: string, old_display: ?string, new_display: ?string, old_value: mixed, new_value: mixed, currency: ?string, sort: int}>
     */
    protected function allFieldChanges(Model $child, array $fields, bool $forDelete): array
    {
        $changes = [];
        $formatter = app(ValueFormatter::class);
        $blank = Chatter::make($child::class);

        foreach ($fields as $index => $field) {
            if ($formatter->isSensitive($field) || in_array($field, $child->getHidden(), true)) {
                continue;
            }

            $value = $child->getAttribute($field);

            $changes[] = $formatter->format(
                $child,
                $blank,
                $field,
                $forDelete ? $value : null,
                $forDelete ? null : $value,
                $index,
            );
        }

        return $changes;
    }

    /**
     * @param  array<int, string>  $fields
     * @return list<array{field: string, label: string, value_type: string, old_display: ?string, new_display: ?string, old_value: mixed, new_value: mixed, currency: ?string, sort: int}>
     */
    protected function changedFieldChanges(Model $child, array $fields): array
    {
        $changes = [];
        $formatter = app(ValueFormatter::class);
        $blank = Chatter::make($child::class);

        foreach ($fields as $index => $field) {
            if (! $child->wasChanged($field) || $formatter->isSensitive($field) || in_array($field, $child->getHidden(), true)) {
                continue;
            }

            $changes[] = $formatter->format(
                $child,
                $blank,
                $field,
                $child->getOriginal($field),
                $child->getAttribute($field),
                $index,
            );
        }

        return $changes;
    }

}
