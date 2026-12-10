<?php

declare(strict_types=1);

namespace FilamentChatter\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;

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
                'channel' => $actor instanceof \Illuminate\Contracts\Auth\Authenticatable ? 'database' : 'mail',
            ],
        );
    }
}
