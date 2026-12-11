<?php

declare(strict_types=1);

namespace Coolsam\Chatter\Tests\Policies;

use Coolsam\Chatter\Tests\Models\Ticket;
use Coolsam\Chatter\Tests\Models\User;

class UpdateOnlyTicketPolicy
{
    public function update(User $user, Ticket $ticket): bool
    {
        return $user->can_update;
    }
}
