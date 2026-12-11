<?php

declare(strict_types=1);

namespace Coolsam\Chatter\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $key
 * @property string $name
 * @property string $subject_type
 * @property string|null $mail_subject
 * @property string|null $body
 * @property array<mixed>|null $default_recipients
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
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
