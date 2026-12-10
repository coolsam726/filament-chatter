<?php

declare(strict_types=1);

namespace FilamentChatter\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class Activity extends Model
{
    protected $table = 'chatter_activities';

    protected $guarded = [];

    protected $casts = [
        'due_at' => 'datetime',
        'completed_at' => 'datetime',
        'cancelled_at' => 'datetime',
    ];

    public function subject(): MorphTo
    {
        return $this->morphTo();
    }

    public function type(): BelongsTo
    {
        return $this->belongsTo(ActivityType::class, 'activity_type_id');
    }

    public function assignee(): MorphTo
    {
        return $this->morphTo();
    }

    public function requester(): MorphTo
    {
        return $this->morphTo();
    }

    public function message(): BelongsTo
    {
        return $this->belongsTo(Message::class, 'message_id');
    }

    public function displayState(): string
    {
        if ($this->status === 'done' || $this->completed_at !== null) {
            return 'done';
        }

        if ($this->status === 'cancelled' || $this->cancelled_at !== null) {
            return 'cancelled';
        }

        $due = $this->due_at;

        if (! $due instanceof CarbonInterface) {
            return 'planned';
        }

        if ($due->copy()->startOfDay()->lt(now()->startOfDay())) {
            return 'overdue';
        }

        if ($due->isSameDay(now())) {
            return 'today';
        }

        return 'planned';
    }

    public function scopeOpen(Builder $query): Builder
    {
        return $query->where('status', 'open');
    }

    public static function nextOpenFor(Model $record): ?self
    {
        return static::query()
            ->open()
            ->with('type')
            ->where('subject_type', $record->getMorphClass())
            ->where('subject_id', $record->getKey())
            ->orderBy('due_at')
            ->first();
    }
}
