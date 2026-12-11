<?php

declare(strict_types=1);

namespace Coolsam\Chatter\Models;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $key
 * @property string $name
 * @property string $subject_type
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Collection<int, ActivityPlanLine> $lines
 */
class ActivityPlan extends Model
{
    protected $table = 'chatter_activity_plans';

    protected $guarded = [];

    /**
     * @return HasMany<ActivityPlanLine, $this>
     */
    public function lines(): HasMany
    {
        return $this->hasMany(ActivityPlanLine::class, 'plan_id')->orderBy('sort');
    }
}
