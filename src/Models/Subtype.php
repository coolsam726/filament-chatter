<?php

declare(strict_types=1);

namespace Coolsam\Chatter\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $key
 * @property string $name
 * @property string|null $description
 * @property bool $internal
 * @property bool $is_default
 * @property int $sequence
 * @property bool $hidden
 * @property string $subject_type
 * @property int|null $parent_id
 * @property string|null $relation_field
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class Subtype extends Model
{
    protected $table = 'chatter_subtypes';

    protected $guarded = [];

    protected $casts = [
        'internal' => 'boolean',
        'is_default' => 'boolean',
        'hidden' => 'boolean',
    ];

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    public static function findFor(string $key, string $subjectType): ?self
    {
        return static::query()
            ->where('key', $key)
            ->whereIn('subject_type', [$subjectType, ''])
            ->orderByRaw('case when subject_type = ? then 0 else 1 end', [$subjectType])
            ->first();
    }
}
