<?php

declare(strict_types=1);

namespace FilamentChatter\Models;

use Illuminate\Database\Eloquent\Model;

class Template extends Model
{
    protected $table = 'chatter_templates';

    protected $guarded = [];

    protected $casts = [
        'default_recipients' => 'array',
    ];

    public static function findFor(string $key, string $subjectType): ?self
    {
        return static::query()
            ->where('key', $key)
            ->whereIn('subject_type', [$subjectType, ''])
            ->orderByRaw('case when subject_type = ? then 0 else 1 end', [$subjectType])
            ->first();
    }
}
