<?php

declare(strict_types=1);

namespace Coolsam\Chatter\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class Alias extends Model
{
    protected $table = 'chatter_aliases';

    protected $guarded = [];

    protected $casts = [
        'alias_defaults' => 'array',
    ];

    public function subject(): MorphTo
    {
        return $this->morphTo();
    }

    public function owner(): MorphTo
    {
        return $this->morphTo();
    }
}
