<?php

declare(strict_types=1);

namespace FilamentChatter\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Facades\Storage;

class Attachment extends Model
{
    protected $table = 'chatter_attachments';

    protected $guarded = [];

    protected $casts = [
        'is_primary' => 'boolean',
    ];

    public function subject(): MorphTo
    {
        return $this->morphTo();
    }

    public function message(): BelongsTo
    {
        return $this->belongsTo(Message::class, 'message_id');
    }

    public function uploader(): MorphTo
    {
        return $this->morphTo();
    }

    public function isPreviewable(): bool
    {
        $mime = (string) $this->mime;

        return str_starts_with($mime, 'image/') || $mime === 'application/pdf';
    }

    public function contents(): ?string
    {
        if (! Storage::disk($this->disk)->exists($this->path)) {
            return null;
        }

        return Storage::disk($this->disk)->get($this->path);
    }
}
