<?php

declare(strict_types=1);

namespace Coolsam\Chatter\Support;

use Illuminate\Database\Eloquent\Model;

class ActorRef
{
    /**
     * @return array{type: class-string<Model>, id: int|string}
     */
    public static function from(Model $model): array
    {
        return [
            'type' => $model->getMorphClass(),
            'id' => $model->getKey(),
        ];
    }

    /**
     * @param  array<int, Model>  $models
     * @return array<int, array{type: class-string<Model>, id: int|string}>
     */
    public static function many(array $models): array
    {
        return array_map(self::from(...), array_values($models));
    }

    /**
     * @param  array{type?: string, id?: int|string}|null  $ref
     */
    public static function find(?array $ref): ?Model
    {
        if ($ref === null || ! isset($ref['type'], $ref['id'])) {
            return null;
        }

        $class = $ref['type'];

        if (! is_string($class) || ! class_exists($class) || ! is_subclass_of($class, Model::class)) {
            return null;
        }

        return $class::query()->find($ref['id']);
    }

    /**
     * @param  array<int, array{type?: string, id?: int|string}>  $refs
     * @return array<int, Model>
     */
    public static function manyFind(array $refs): array
    {
        $models = [];

        foreach ($refs as $ref) {
            $model = self::find($ref);

            if ($model instanceof Model) {
                $models[] = $model;
            }
        }

        return $models;
    }

    public static function name(Model $model): string
    {
        if (method_exists($model, 'getChatterName')) {
            return (string) $model->getChatterName();
        }

        $name = $model->getAttribute('name');

        if (is_string($name) && $name !== '') {
            return $name;
        }

        $email = self::email($model);

        return $email ?? class_basename($model).' #'.$model->getKey();
    }

    public static function email(Model $model): ?string
    {
        if (method_exists($model, 'getChatterEmail')) {
            $email = $model->getChatterEmail();

            return is_string($email) && $email !== '' ? strtolower($email) : null;
        }

        $email = $model->getAttribute('email');

        return is_string($email) && $email !== '' ? strtolower($email) : null;
    }

    public static function key(Model $model): string
    {
        return $model->getMorphClass().':'.$model->getKey();
    }
}
