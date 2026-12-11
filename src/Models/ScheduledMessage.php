<?php

declare(strict_types=1);

namespace Coolsam\Chatter\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $subject_type
 * @property int $subject_id
 * @property string|null $author_type
 * @property int|null $author_id
 * @property int|null $parent_id
 * @property string $kind
 * @property string|null $mail_subject
 * @property string|null $body
 * @property Carbon|null $scheduled_at
 * @property array<mixed>|null $to_recipients
 * @property array<mixed>|null $cc_recipients
 * @property array<mixed>|null $attachment_paths
 * @property int|null $posted_message_id
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Message|null $parent
 * @property-read Model|null $author
 * @property-read Model|null $subject
 */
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

    /**
     * @return BelongsTo<Message, $this>
     */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(Message::class, 'parent_id');
    }

    public function postedMessage(): BelongsTo
    {
        return $this->belongsTo(Message::class, 'posted_message_id');
    }
}
