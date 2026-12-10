<?php

declare(strict_types=1);

namespace FilamentChatter\Tests\Models;

use FilamentChatter\Models\Concerns\HasChatterAlias;
use FilamentChatter\Models\Concerns\InteractsWithChatter;
use Illuminate\Database\Eloquent\Model;

class Project extends Model
{
    use HasChatterAlias;
    use InteractsWithChatter;

    protected $guarded = [];

    public function chatterAliasLocalPart(): string
    {
        return 'jobs';
    }

    public function chatterAliasTargetModel(): string
    {
        return Ticket::class;
    }
}
