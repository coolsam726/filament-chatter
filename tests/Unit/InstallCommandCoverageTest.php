<?php

declare(strict_types=1);

namespace Coolsam\Chatter\Tests\Unit;

use Coolsam\Chatter\Installation\InstallationReport;
use Coolsam\Chatter\Installation\InstallationRequest;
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

        $installer = new FakeInstaller($report);
        $command = new FakeInstallCommand($installer);
        $command->setLaravel($this->app);

        $tester = new CommandTester($command);
        $status = $tester->execute([], ['interactive' => false]);

        $this->assertSame(0, $status);
        $this->assertStringContainsString('Published', $tester->getDisplay());
        $this->assertStringContainsString('installed', $tester->getDisplay());
        $this->assertInstanceOf(InstallationRequest::class, $installer->lastRequest);
        $this->assertTrue($installer->lastRequest->migrate);
        $this->assertNull($installer->lastRequest->panels);
    }

    public function test_non_interactive_respects_no_migrate_and_skip_panels(): void
    {
        $report = new InstallationReport;
        $report->add('Config', 'Published');

        $installer = new FakeInstaller($report);
        $command = new FakeInstallCommand($installer);
        $command->setLaravel($this->app);

        $tester = new CommandTester($command);
        $status = $tester->execute([
            '--no-migrate' => true,
            '--skip-panels' => true,
        ], ['interactive' => false]);

        $this->assertSame(0, $status);
        $this->assertInstanceOf(InstallationRequest::class, $installer->lastRequest);
        $this->assertFalse($installer->lastRequest->migrate);
        $this->assertSame([], $installer->lastRequest->panels);
        $this->assertTrue($installer->lastRequest->publishMigrations);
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

    public function test_quick_and_from_options_factories(): void
    {
        $quick = InstallationRequest::quick();
        $this->assertTrue($quick->publishConfig);
        $this->assertTrue($quick->migrate);
        $this->assertNull($quick->panels);
        $this->assertFalse($quick->writeConfigValues);

        $noMigrate = InstallationRequest::fromOptions(noMigrate: true, skipPanels: true);
        $this->assertFalse($noMigrate->migrate);
        $this->assertSame([], $noMigrate->panels);

        $unattended = InstallationRequest::unattended();
        $this->assertTrue($unattended->migrate);
        $this->assertNull($unattended->panels);
    }
}
