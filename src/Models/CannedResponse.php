<?php

declare(strict_types=1);

namespace FilamentChatter\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class CannedResponse extends Model
{
    protected $table = 'chatter_canned_responses';

    protected $guarded = [];

    public function scopeForSubject(Builder $query, string $subjectType): Builder
    {
        return $query->whereIn('subject_type', [$subjectType, ''])->orderBy('shortcut');
    }
}
