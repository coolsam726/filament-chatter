<?php

declare(strict_types=1);

namespace Coolsam\Chatter\Tests\Models;

use Coolsam\Chatter\Models\Concerns\HasChatterAlias;
use Coolsam\Chatter\Models\Concerns\InteractsWithChatter;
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
