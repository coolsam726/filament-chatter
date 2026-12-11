<?php

declare(strict_types=1);

namespace Coolsam\Chatter\Tests\Models;

use Coolsam\Chatter\Models\Concerns\InteractsWithChatter;
use Illuminate\Database\Eloquent\Model;

class Ticket extends Model
{
    use InteractsWithChatter;

    protected $guarded = [];
}
