<?php

declare(strict_types=1);

namespace Coolsam\Chatter\Tests\Policies;

use Coolsam\Chatter\Models\Message;
use Coolsam\Chatter\Tests\Models\User;

class PermissiveMessagePolicy
{
    public function updateAny(User $user, Message $message): bool
    {
        return true;
    }

    public function deleteAny(User $user, Message $message): bool
    {
        return true;
    }

    public function update(User $user, Message $message): bool
    {
        return true;
    }

    public function delete(User $user, Message $message): bool
    {
        return true;
    }
}
