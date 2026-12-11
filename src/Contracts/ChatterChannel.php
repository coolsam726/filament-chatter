<?php

declare(strict_types=1);

namespace Coolsam\Chatter\Contracts;

use Coolsam\Chatter\Models\Message;
use Illuminate\Database\Eloquent\Model;

interface ChatterChannel
{
    public function key(): string;

    public function send(Message $message, Model $recipient): void;
}
