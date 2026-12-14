<?php

declare(strict_types=1);

namespace Coolsam\Chatter\Tests\Feature;

use Coolsam\Chatter\Tests\TestCase;
use Filament\Facades\Filament;
use Filament\Panel;
use Workbench\App\Providers\WorkbenchPanelProvider;

class WorkbenchPanelTest extends TestCase
{
    public function test_workbench_panel_provider_registers_chatter_plugin(): void
    {
        $provider = new WorkbenchPanelProvider(app());
        $panel = $provider->panel(Panel::make());

        $this->assertSame('workbench', $panel->getId());
        $this->assertTrue($panel->hasPlugin('chatter'));
        $this->assertSame('admin', $panel->getPath());
    }

    public function test_admin_test_panel_exposes_chatter_pages(): void
    {
        $panel = Filament::getPanel('admin');

        $this->assertTrue($panel->hasPlugin('chatter'));
        $this->assertNotEmpty($panel->getResources());
    }
}
