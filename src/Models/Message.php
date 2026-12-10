<?php

declare(strict_types=1);

namespace FilamentChatter\Models;

use FilamentChatter\Chatter\ChatterSettings;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class Message extends Model
{
    use SoftDeletes;

    protected $table = 'chatter_messages';

    protected $guarded = [];

    protected $casts = [
        'to_recipients' => 'array',
        'cc_recipients' => 'array',
        'mentioned' => 'array',
        'edited_at' => 'datetime',
        'pinned_at' => 'datetime',
        'scheduled_at' => 'datetime',
    ];

    public function subject(): MorphTo
    {
        return $this->morphTo();
    }

    public function author(): MorphTo
    {
        return $this->morphTo();
    }

    public function subtype(): BelongsTo
    {
        return $this->belongsTo(Subtype::class, 'subtype_id');
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function replies(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    public function trackingValues(): HasMany
    {
        return $this->hasMany(TrackingValue::class, 'message_id')->orderBy('sort');
    }

    public function notifications(): HasMany
    {
        return $this->hasMany(ChatterNotification::class, 'message_id');
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(Attachment::class, 'message_id');
    }

    public function reactions(): HasMany
    {
        return $this->hasMany(Reaction::class, 'message_id');
    }

    public function linkPreviews(): HasMany
    {
        return $this->hasMany(LinkPreview::class, 'message_id');
    }

    public function authorName(): string
    {
        $author = $this->author;

        if ($author instanceof Model) {
            return \FilamentChatter\Support\ActorRef::name($author);
        }

        if (filled($this->email_from)) {
            return (string) $this->email_from;
        }

        return ChatterSettings::$systemAuthor;
    }

    public function scopeForSubject(Builder $query, Model $subject): Builder
    {
        return $query
            ->where('subject_type', $subject->getMorphClass())
            ->where('subject_id', $subject->getKey());
    }

    public function scopePublicOnly(Builder $query): Builder
    {
        return $query->whereHas('subtype', fn (Builder $subtype): Builder => $subtype->where('internal', false));
    }
}
