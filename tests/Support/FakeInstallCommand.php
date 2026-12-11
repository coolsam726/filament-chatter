<?php

declare(strict_types=1);

namespace Coolsam\Chatter\Tests\Support;

use Coolsam\Chatter\Console\InstallCommand;
use Coolsam\Chatter\Installation\Installer;

class FakeInstallCommand extends InstallCommand
{
    public function __construct(private Installer $fakeInstaller)
    {
        parent::__construct();
    }

    protected function installer(): Installer
    {
        return $this->fakeInstaller;
    }
}
