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

    public function isImage(): bool
    {
        return str_starts_with($this->mimeType(), 'image/');
    }

    public function isPdf(): bool
    {
        return $this->mimeType() === 'application/pdf';
    }

    public function isPlainText(): bool
    {
        return $this->mimeType() === 'text/plain';
    }

    public function isPreviewable(): bool
    {
        if ($this->isImage() || $this->isPdf()) {
            return true;
        }

        return $this->isPlainText() && $this->isStored();
    }

    public function isStored(): bool
    {
        if (! is_string($this->path) || $this->path === '') {
            return false;
        }

        $disk = is_string($this->disk) && $this->disk !== '' ? $this->disk : 'local';

        return Storage::disk($disk)->exists($this->path);
    }

    public function extensionLabel(): string
    {
        $extension = pathinfo((string) $this->name, PATHINFO_EXTENSION);
        $label = strtoupper(substr($extension, 0, 4));

        return $label !== '' ? $label : 'FILE';
    }

    private function mimeType(): string
    {
        $mime = strtolower(trim((string) $this->mime));
        $separator = strpos($mime, ';');

        if ($separator !== false) {
            $mime = trim(substr($mime, 0, $separator));
        }

        return $mime;
    }

    public function contents(): ?string
    {
        if (! Storage::disk($this->disk)->exists($this->path)) {
            return null;
        }

        return Storage::disk($this->disk)->get($this->path);
    }
}
