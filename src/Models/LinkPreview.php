<?php

declare(strict_types=1);

namespace FilamentChatter\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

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
