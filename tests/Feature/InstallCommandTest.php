<?php

declare(strict_types=1);

namespace Coolsam\Chatter\Tests\Feature;

use Coolsam\Chatter\Console\InstallCommand;
use Coolsam\Chatter\Tests\TestCase;
use Illuminate\Support\Facades\Artisan;

class InstallCommandTest extends TestCase
{
    public function test_the_install_command_is_registered(): void
    {
        $command = Artisan::all()['filament-chatter:install'] ?? null;

        $this->assertInstanceOf(InstallCommand::class, $command);
        $this->assertContains('chatter:install', $command->getAliases());
        $this->assertTrue($command->getDefinition()->hasOption('advanced'));
        $this->assertTrue($command->getDefinition()->hasOption('no-migrate'));
        $this->assertTrue($command->getDefinition()->hasOption('skip-panels'));
    }
}
