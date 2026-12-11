<?php

declare(strict_types=1);

namespace Coolsam\Chatter\Tests\Policies;

use Coolsam\Chatter\Tests\Models\Order;
use Coolsam\Chatter\Tests\Models\User;

class RichOrderPolicy extends OrderPolicy
{
    public function viewChatter(User $user, Order $order): bool
    {
        return true;
    }

    public function postChatter(User $user, Order $order): bool
    {
        return true;
    }

    public function manageChatterFollowers(User $user, Order $order): bool
    {
        return true;
    }
}
