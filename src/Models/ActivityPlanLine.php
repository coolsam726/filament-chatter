<?php

declare(strict_types=1);

namespace Coolsam\Chatter\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ActivityPlanLine extends Model
{
    protected $table = 'chatter_activity_plan_lines';

    protected $guarded = [];

    public function plan(): BelongsTo
    {
        return $this->belongsTo(ActivityPlan::class, 'plan_id');
    }
}
