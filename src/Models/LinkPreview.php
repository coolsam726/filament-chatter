<?php

declare(strict_types=1);

namespace Coolsam\Chatter\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $message_id
 * @property string $url
 * @property string|null $title
 * @property string|null $description
 * @property string|null $image_url
 * @property bool $hidden
 * @property string $status
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class LinkPreview extends Model
{
    protected $table = 'chatter_link_previews';

    protected $guarded = [];

    protected $casts = [
        'hidden' => 'boolean',
    ];

    public function message(): BelongsTo
    {
        return $this->belongsTo(Message::class, 'message_id');
    }
}
