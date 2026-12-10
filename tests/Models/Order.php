<?php

declare(strict_types=1);

namespace FilamentChatter\Tests\Models;

use FilamentChatter\Models\Concerns\InteractsWithChatter;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Order extends Model
{
    use InteractsWithChatter;

    protected $guarded = [];

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assignee_id');
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Contact::class, 'customer_id');
    }
}
