<?php

declare(strict_types=1);

namespace Coolsam\Chatter\Tests\Unit;

use Coolsam\Chatter\Installation\InstallationReport;
use Coolsam\Chatter\Tests\Support\FakeInstallCommand;
use Coolsam\Chatter\Tests\Support\FakeInstaller;
use Coolsam\Chatter\Tests\TestCase;
use Symfony\Component\Console\Tester\CommandTester;

class InstallCommandCoverageTest extends TestCase
{
    public function test_non_interactive_install_succeeds(): void
    {
        $report = new InstallationReport;
        $report->add('Config', 'Published');
        $report->note('Ready');

        $command = new FakeInstallCommand(new FakeInstaller($report));
        $command->setLaravel($this->app);

        $tester = new CommandTester($command);
        $status = $tester->execute([], ['interactive' => false]);

        $this->assertSame(0, $status);
        $this->assertStringContainsString('Published', $tester->getDisplay());
        $this->assertStringContainsString('installed', $tester->getDisplay());
    }

    public function test_failed_install_returns_failure_status(): void
    {
        $report = new InstallationReport;
        $report->add('Panels', 'Failed');
        $report->note('Could not write');
        $report->failed = true;

        $command = new FakeInstallCommand(new FakeInstaller($report));
        $command->setLaravel($this->app);

        $tester = new CommandTester($command);
        $status = $tester->execute([], ['interactive' => false]);

        $this->assertSame(1, $status);
        $this->assertStringContainsString('partly installed', $tester->getDisplay());
    }
}
