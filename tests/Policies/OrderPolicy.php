<?php

declare(strict_types=1);

namespace Coolsam\Chatter\Tests\Policies;

use Coolsam\Chatter\Tests\Models\Order;
use Coolsam\Chatter\Tests\Models\User;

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
