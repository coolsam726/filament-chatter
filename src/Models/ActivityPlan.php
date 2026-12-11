<?php

declare(strict_types=1);

namespace Coolsam\Chatter\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ActivityPlan extends Model
{
    protected $table = 'chatter_activity_plans';

    protected $guarded = [];

    public function lines(): HasMany
    {
        return $this->hasMany(ActivityPlanLine::class, 'plan_id')->orderBy('sort');
    }
}
