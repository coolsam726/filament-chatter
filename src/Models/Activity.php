<?php

declare(strict_types=1);

namespace Coolsam\Chatter\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string|null $subject_type
 * @property int|null $subject_id
 * @property int $activity_type_id
 * @property string|null $summary
 * @property string|null $note
 * @property Carbon|null $due_at
 * @property string|null $assignee_type
 * @property int|null $assignee_id
 * @property string|null $requester_type
 * @property int|null $requester_id
 * @property string $status
 * @property Carbon|null $completed_at
 * @property Carbon|null $cancelled_at
 * @property string|null $feedback
 * @property int|null $message_id
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read ActivityType|null $type
 * @property-read Model|null $assignee
 * @property-read Message|null $message
 */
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
