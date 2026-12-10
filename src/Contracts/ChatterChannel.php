<?php

declare(strict_types=1);

namespace FilamentChatter\Contracts;

use FilamentChatter\Models\Message;
use Illuminate\Database\Eloquent\Model;

interface ChatterChannel
{
    public function key(): string;

    public function send(Message $message, Model $recipient): void;
}
