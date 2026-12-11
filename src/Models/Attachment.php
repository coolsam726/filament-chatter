<?php

declare(strict_types=1);

namespace Coolsam\Chatter\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

/**
 * @property int $id
 * @property string $uuid
 * @property string $subject_type
 * @property int $subject_id
 * @property int|null $message_id
 * @property string $disk
 * @property string $path
 * @property string $name
 * @property string|null $mime
 * @property int $size
 * @property string|null $uploader_type
 * @property int|null $uploader_id
 * @property bool $is_primary
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Message|null $message
 */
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
