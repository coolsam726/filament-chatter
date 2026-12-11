<?php

declare(strict_types=1);

namespace Coolsam\Chatter\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $message_id
 * @property string $field
 * @property string $label
 * @property int $sort
 * @property string $value_type
 * @property string|null $old_display
 * @property string|null $new_display
 * @property array<mixed>|null $old_value
 * @property array<mixed>|null $new_value
 * @property string|null $currency
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class TrackingValue extends Model
{
    protected $table = 'chatter_tracking_values';

    protected $guarded = [];

    protected $casts = [
        'old_value' => 'array',
        'new_value' => 'array',
    ];

    public function message(): BelongsTo
    {
        return $this->belongsTo(Message::class, 'message_id');
    }
}
