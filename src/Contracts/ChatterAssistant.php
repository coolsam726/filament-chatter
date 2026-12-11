<?php

declare(strict_types=1);

namespace Coolsam\Chatter\Contracts;

use Illuminate\Database\Eloquent\Model;

interface ChatterAssistant
{
    public function draft(string $prompt, Model $record): string;

    /**
     * @param  iterable<int, mixed>  $messages
     */
    public function summarize(Model $record, iterable $messages): string;
}
