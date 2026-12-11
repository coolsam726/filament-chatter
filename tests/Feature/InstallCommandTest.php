<?php

declare(strict_types=1);

namespace FilamentChatter\Tests\Feature;

use FilamentChatter\Console\InstallCommand;
use FilamentChatter\Tests\TestCase;
use Illuminate\Support\Facades\Artisan;

class InstallCommandTest extends TestCase
{
    public function test_the_install_command_is_registered(): void
    {
        $command = Artisan::all()['filament-chatter:install'] ?? null;

        $this->assertInstanceOf(InstallCommand::class, $command);
        $this->assertContains('chatter:install', $command->getAliases());
    }
}
