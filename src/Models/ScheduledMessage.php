<?php

declare(strict_types=1);

namespace Coolsam\Chatter\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class ScheduledMessage extends Model
{
    protected $table = 'chatter_scheduled_messages';

    protected $guarded = [];

    protected $casts = [
        'scheduled_at' => 'datetime',
        'to_recipients' => 'array',
        'cc_recipients' => 'array',
        'attachment_paths' => 'array',
    ];

    public function subject(): MorphTo
    {
        return $this->morphTo();
    }

    public function author(): MorphTo
    {
        return $this->morphTo();
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(Message::class, 'parent_id');
    }

    public function postedMessage(): BelongsTo
    {
        return $this->belongsTo(Message::class, 'posted_message_id');
    }
}
