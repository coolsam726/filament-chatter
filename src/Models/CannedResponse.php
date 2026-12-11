<?php

declare(strict_types=1);

namespace Coolsam\Chatter\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $shortcut
 * @property string $body
 * @property string $subject_type
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class CannedResponse extends Model
{
    protected $table = 'chatter_canned_responses';

    protected $guarded = [];

    public function scopeForSubject(Builder $query, string $subjectType): Builder
    {
        return $query->whereIn('subject_type', [$subjectType, ''])->orderBy('shortcut');
    }
}
