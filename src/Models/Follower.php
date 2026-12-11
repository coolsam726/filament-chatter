<?php

declare(strict_types=1);

namespace Coolsam\Chatter\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $subject_type
 * @property int $subject_id
 * @property string $actor_type
 * @property int $actor_id
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class Follower extends Model
{
    protected $table = 'chatter_followers';

    protected $guarded = [];

    public function subject(): MorphTo
    {
        return $this->morphTo();
    }

    public function actor(): MorphTo
    {
        return $this->morphTo();
    }

    public function subtypes(): BelongsToMany
    {
        return $this->belongsToMany(Subtype::class, 'chatter_follower_subtype', 'follower_id', 'subtype_id');
    }

    public function scopeForSubject(Builder $query, Model $subject): Builder
    {
        return $query
            ->where('subject_type', $subject->getMorphClass())
            ->where('subject_id', $subject->getKey());
    }
}
