<?php

declare(strict_types=1);

namespace Workbench\App\Providers;

use Coolsam\Chatter\ChatterPlugin;
use Filament\Panel;
use Filament\PanelProvider;

class WorkbenchPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->id('workbench')
            ->default()
            ->path('admin')
            ->plugin(
                ChatterPlugin::make()
                    ->systemAuthor('System')
                    ->settingsNavigation(),
            );
    }
}
