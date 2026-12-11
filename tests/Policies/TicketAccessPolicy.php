<?php

declare(strict_types=1);

namespace FilamentChatter\Tests\Policies;

use FilamentChatter\Tests\Models\Ticket;
use FilamentChatter\Tests\Models\User;

class TicketAccessPolicy
{
    public function view(User $user, Ticket $ticket): bool
    {
        return $user->can_view;
    }

    public function update(User $user, Ticket $ticket): bool
    {
        return $user->can_update;
    }
}
