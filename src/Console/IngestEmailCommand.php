<?php

declare(strict_types=1);

namespace FilamentChatter\Console;

use FilamentChatter\Chatter\Chatter;
use Illuminate\Console\Command;

class IngestEmailCommand extends Command
{
    protected $signature = 'chatter:ingest-email {path : Path to a raw MIME file}';

    protected $description = 'Route an inbound email into a chatter thread';

    public function handle(): int
    {
        $path = (string) $this->argument('path');
        $raw = file_get_contents($path);

        if ($raw === false) {
            $this->error('Unable to read that file.');

            return self::FAILURE;
        }

        $message = Chatter::ingestEmail($raw);

        if ($message === null) {
            $this->warn('The message was not routed.');

            return self::FAILURE;
        }

        $this->info('Posted message '.$message->id.'.');

        return self::SUCCESS;
    }
}
