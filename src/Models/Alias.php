<?php

declare(strict_types=1);

namespace Coolsam\Chatter\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $local_part
 * @property string|null $subject_type
 * @property int|null $subject_id
 * @property string $target_subject_type
 * @property array<mixed>|null $alias_defaults
 * @property string|null $owner_type
 * @property int|null $owner_id
 * @property string $policy
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Model|null $owner
 * @property-read Model|null $subject
 */
class Alias extends Model
{
    protected $table = 'chatter_aliases';

    protected $guarded = [];

    protected $casts = [
        'alias_defaults' => 'array',
    ];

    public function subject(): MorphTo
    {
        return $this->morphTo();
    }

    public function owner(): MorphTo
    {
        return $this->morphTo();
    }
}
