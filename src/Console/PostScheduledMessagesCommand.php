<?php

declare(strict_types=1);

namespace Coolsam\Chatter\Console;

use Coolsam\Chatter\Services\ChatterService;
use Illuminate\Console\Command;

class PostScheduledMessagesCommand extends Command
{
    protected $signature = 'chatter:send-scheduled';

    protected $description = 'Post chatter messages whose scheduled time has arrived';

    public function handle(ChatterService $chatter): int
    {
        $count = $chatter->publishDueScheduled();
        $this->info("Posted {$count} scheduled messages.");

        return self::SUCCESS;
    }
}
