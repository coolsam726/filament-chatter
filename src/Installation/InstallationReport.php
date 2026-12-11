<?php

declare(strict_types=1);

namespace Coolsam\Chatter\Installation;

class InstallationReport
{
    /**
     * @var array<int, array{0: string, 1: string}>
     */
    public array $rows = [];

    /**
     * @var array<int, string>
     */
    public array $notes = [];

    public bool $failed = false;

    public function add(string $step, string $result): void
    {
        $this->rows[] = [$step, $result];
    }

    public function note(string $message): void
    {
        $this->notes[] = $message;
    }
}
