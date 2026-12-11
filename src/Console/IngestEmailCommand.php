<?php

declare(strict_types=1);

namespace Coolsam\Chatter\Console;

use Coolsam\Chatter\Chatter\Chatter;
use Illuminate\Console\Command;

class IngestEmailCommand extends Command
{
    protected $signature = 'chatter:ingest-email {path : Path to a raw MIME file}';

    protected $description = 'Route an inbound email into a chatter thread';

    public function handle(): int
    {
        $path = (string) $this->argument('path');

        if (! is_readable($path)) {
            $this->error('Unable to read that file.');

            return self::FAILURE;
        }

        $raw = (string) file_get_contents($path);

        $message = Chatter::ingestEmail($raw);

        if ($message === null) {
            $this->warn('The message was not routed.');

            return self::FAILURE;
        }

        $this->info('Posted message '.$message->id.'.');

        return self::SUCCESS;
    }
}
