<?php

declare(strict_types=1);

namespace FilamentChatter\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ActivityType extends Model
{
    protected $table = 'chatter_activity_types';

    protected $guarded = [];

    protected $casts = [
        'active' => 'boolean',
    ];

    public function nextType(): BelongsTo
    {
        return $this->belongsTo(self::class, 'next_type_id');
    }

    public function template(): BelongsTo
    {
        return $this->belongsTo(Template::class, 'template_id');
    }

    public static function findFor(string $key, ?string $subjectType = null): ?self
    {
        $query = static::query()->where('key', $key)->where('active', true);

        if ($subjectType !== null) {
            $query->whereIn('subject_type', [$subjectType, ''])
                ->orderByRaw('case when subject_type = ? then 0 else 1 end', [$subjectType]);
        }

        return $query->first();
    }
}
