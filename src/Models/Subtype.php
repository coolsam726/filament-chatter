<?php

declare(strict_types=1);

namespace FilamentChatter\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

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
