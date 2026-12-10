<?php

declare(strict_types=1);

namespace FilamentChatter\Tests\Policies;

use FilamentChatter\Tests\Models\Order;
use FilamentChatter\Tests\Models\User;

class OrderPolicy
{
    public function view(User $user, Order $order): bool
    {
        return $user->can_view;
    }

    public function update(User $user, Order $order): bool
    {
        return $user->can_update;
    }
}
