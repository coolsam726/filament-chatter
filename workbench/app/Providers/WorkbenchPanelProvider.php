<?php

declare(strict_types=1);

namespace Workbench\App\Providers;

use Filament\Panel;
use Filament\PanelProvider;
use FilamentChatter\ChatterPlugin;

class WorkbenchPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->id('workbench')
            ->default()
            ->path('admin')
            ->plugin(ChatterPlugin::make());
    }
}
