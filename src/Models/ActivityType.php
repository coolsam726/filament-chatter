<?php

declare(strict_types=1);

namespace Coolsam\Chatter\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $key
 * @property string $name
 * @property string $category
 * @property string|null $icon
 * @property int $delay_count
 * @property string $delay_unit
 * @property string|null $default_note
 * @property string $assignee_strategy
 * @property string $subject_type
 * @property int|null $next_type_id
 * @property int|null $template_id
 * @property bool $active
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read ActivityType|null $nextType
 */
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
