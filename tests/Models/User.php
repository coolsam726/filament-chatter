<?php

declare(strict_types=1);

namespace Coolsam\Chatter\Tests\Models;

use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    use Notifiable;

    protected $guarded = [];

    protected $casts = [
        'is_internal' => 'boolean',
        'can_view' => 'boolean',
        'can_update' => 'boolean',
    ];
}
