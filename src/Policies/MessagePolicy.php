<?php

declare(strict_types=1);

namespace Coolsam\Chatter\Policies;

use Coolsam\Chatter\Models\Message;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;

/**
 * Optional policy a host can register with Gate::policy(Message::class, MessagePolicy::class).
 * The chatter authorizer already allows authors to edit and delete their own messages when this is not registered.
 */
class MessagePolicy
{
    public function update(Authenticatable $user, Message $message): bool
    {
        return $this->owns($user, $message);
    }

    public function delete(Authenticatable $user, Message $message): bool
    {
        return $this->owns($user, $message);
    }

    public function updateAny(Authenticatable $user, Message $message): bool
    {
        return false;
    }

    public function deleteAny(Authenticatable $user, Message $message): bool
    {
        return false;
    }

    protected function owns(Authenticatable $user, Message $message): bool
    {
        if (! $user instanceof Model || $message->author_id === null) {
            return false;
        }

        return $message->author_type === $user->getMorphClass()
            && (string) $message->author_id === (string) $user->getKey();
    }
}
