<?php

declare(strict_types=1);

namespace Coolsam\Chatter\Models;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $user_type
 * @property int $user_id
 * @property string $channel
 * @property string|null $signature
 * @property bool $include_signature
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class Preference extends Model
{
    protected $table = 'chatter_preferences';

    protected $guarded = [];

    protected $casts = [
        'include_signature' => 'boolean',
    ];

    public function user(): MorphTo
    {
        return $this->morphTo();
    }

    public static function forActor(Model $actor): self
    {
        return static::query()->firstOrCreate(
            [
                'user_type' => $actor->getMorphClass(),
                'user_id' => $actor->getKey(),
            ],
            [
                'channel' => $actor instanceof Authenticatable ? 'database' : 'mail',
            ],
        );
    }
}
