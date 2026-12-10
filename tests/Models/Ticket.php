<?php

declare(strict_types=1);

namespace FilamentChatter\Tests\Models;

use FilamentChatter\Models\Concerns\InteractsWithChatter;
use Illuminate\Database\Eloquent\Model;

class Ticket extends Model
{
    use InteractsWithChatter;

    protected $guarded = [];
}
