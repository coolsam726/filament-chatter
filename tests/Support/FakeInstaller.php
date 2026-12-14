<?php

declare(strict_types=1);

namespace Coolsam\Chatter\Tests\Support;

use Coolsam\Chatter\Installation\ApplicationScanner;
use Coolsam\Chatter\Installation\InstallationReport;
use Coolsam\Chatter\Installation\InstallationRequest;
use Coolsam\Chatter\Installation\Installer;

class FakeInstaller extends Installer
{
    public ?InstallationRequest $lastRequest = null;

    public function __construct(private InstallationReport $report)
    {
        parent::__construct(
            scanner: new ApplicationScanner(sys_get_temp_dir()),
            publishConfig: static fn (): null => null,
            publishMigrations: static fn (): null => null,
            migrate: static fn (): int => 0,
        );
    }

    public function run(InstallationRequest $request): InstallationReport
    {
        $this->lastRequest = $request;

        return $this->report;
    }
}
