<?php

declare(strict_types=1);

namespace FilamentChatter\Tests\Providers;

use Filament\Panel;
use Filament\PanelProvider;
use FilamentChatter\ChatterPlugin;
use FilamentChatter\Tests\Resources\OrderResource;
use FilamentChatter\Tests\Resources\TicketResource;

class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->id('admin')
            ->default()
            ->path('admin')
            ->plugin(ChatterPlugin::make())
            ->resources([
                OrderResource::class,
                TicketResource::class,
            ]);
    }
}
