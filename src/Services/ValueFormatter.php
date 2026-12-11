<?php

declare(strict_types=1);

namespace Coolsam\Chatter\Services;

use BackedEnum;
use Carbon\CarbonInterface;
use Coolsam\Chatter\Chatter\Chatter;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use UnitEnum;

class ValueFormatter
{
    /**
     * @return array{field: string, label: string, value_type: string, old_display: ?string, new_display: ?string, old_value: mixed, new_value: mixed, currency: ?string, sort: int}
     */
    public function format(Model $record, Chatter $configuration, string $field, mixed $old, mixed $new, int $sort): array
    {
        $currencyAttribute = $configuration->money[$field] ?? null;

        if ($currencyAttribute !== null) {
            $currency = (string) ($record->getAttribute($currencyAttribute) ?? '');

            return $this->row($field, 'money', $this->moneyDisplay($old, $currency), $this->moneyDisplay($new, $currency), ['amount' => $old, 'currency' => $currency], ['amount' => $new, 'currency' => $currency], $currency, $sort);
        }

        $related = $this->relatedModel($record, $field);

        if ($related !== null) {
            $title = $configuration->relationTitles[$field] ?? null;

            return $this->row(
                $field,
                'string',
                $this->relatedDisplay($related, $old, $title),
                $this->relatedDisplay($related, $new, $title),
                $old,
                $new,
                null,
                $sort,
            );
        }

        $cast = $record->getCasts()[$field] ?? null;

        if (in_array($cast, ['bool', 'boolean'], true) || is_bool($old) || is_bool($new)) {
            return $this->row($field, 'boolean', $this->boolDisplay($old), $this->boolDisplay($new), (bool) $old, (bool) $new, null, $sort);
        }

        if ($old instanceof DateTimeInterface || $new instanceof DateTimeInterface || in_array($cast, ['date', 'datetime', 'immutable_date', 'immutable_datetime'], true)) {
            return $this->row($field, 'datetime', $this->dateDisplay($old), $this->dateDisplay($new), $this->datePayload($old), $this->datePayload($new), null, $sort);
        }

        if (in_array($cast, ['int', 'integer', 'float', 'double', 'decimal', 'real'], true) || is_int($old) || is_float($old) || is_int($new) || is_float($new)) {
            return $this->row($field, 'number', $this->scalar($old), $this->scalar($new), $old, $new, null, $sort);
        }

        return $this->row($field, 'string', $this->scalar($old), $this->scalar($new), $this->scalar($old), $this->scalar($new), null, $sort);
    }

    public function isSensitive(string $field): bool
    {
        $normalized = strtolower($field);

        return in_array($normalized, ['password', 'remember_token', 'password_confirmation'], true)
            || str_contains($normalized, 'password')
            || str_ends_with($normalized, '_token')
            || str_ends_with($normalized, '_secret');
    }

    /**
     * @return array{field: string, label: string, value_type: string, old_display: ?string, new_display: ?string, old_value: mixed, new_value: mixed, currency: ?string, sort: int}
     */
    protected function row(string $field, string $type, ?string $oldDisplay, ?string $newDisplay, mixed $oldValue, mixed $newValue, ?string $currency, int $sort): array
    {
        return [
            'field' => $field,
            'label' => Str::headline($field),
            'value_type' => $type,
            'old_display' => $oldDisplay,
            'new_display' => $newDisplay,
            'old_value' => $oldValue,
            'new_value' => $newValue,
            'currency' => $currency,
            'sort' => $sort,
        ];
    }

    protected function relatedModel(Model $record, string $field): ?Model
    {
        if (! str_ends_with($field, '_id')) {
            return null;
        }

        $relation = Str::beforeLast($field, '_id');

        if (! method_exists($record, $relation)) {
            return null;
        }

        $value = $record->{$relation}();

        if (! $value instanceof Relation) {
            return null;
        }

        return $value->getRelated();
    }

    protected function relatedDisplay(Model $related, mixed $id, ?string $title): ?string
    {
        if ($id === null || $id === '') {
            return null;
        }

        $model = $related->newQuery()->find($id);

        if (! $model instanceof Model) {
            return (string) $id;
        }

        $candidates = array_values(array_filter([$title, 'name', 'title', 'email', 'reference']));

        foreach ($candidates as $attribute) {
            $value = $model->getAttribute($attribute);

            if (filled($value) && is_scalar($value)) {
                return (string) $value;
            }
        }

        return (string) $model->getKey();
    }

    protected function boolDisplay(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        return filter_var($value, FILTER_VALIDATE_BOOL) ? 'Yes' : 'No';
    }

    protected function dateDisplay(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        $date = $value instanceof DateTimeInterface ? Carbon::instance($value instanceof CarbonInterface ? $value : Carbon::parse($value)) : Carbon::parse((string) $value);

        return $date->timezone(config('app.timezone'))->format('M j, Y H:i');
    }

    protected function datePayload(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        $date = $value instanceof DateTimeInterface ? Carbon::instance($value instanceof CarbonInterface ? $value : Carbon::parse($value)) : Carbon::parse((string) $value);

        return $date->toIso8601String();
    }

    protected function moneyDisplay(mixed $amount, string $currency): ?string
    {
        if ($amount === null || $amount === '') {
            return null;
        }

        $formatted = is_numeric($amount) ? number_format((float) $amount, 2, '.', '') : (string) $amount;

        return trim($formatted.' '.$currency);
    }

    protected function scalar(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        if ($value instanceof BackedEnum) {
            return method_exists($value, 'getLabel') ? (string) $value->getLabel() : (string) $value->value;
        }

        if ($value instanceof UnitEnum) {
            return $value->name;
        }

        if (is_array($value)) {
            return json_encode($value) ?: null;
        }

        if (is_bool($value)) {
            return $value ? 'Yes' : 'No';
        }

        if (is_scalar($value)) {
            return (string) $value;
        }

        return null;
    }
}
