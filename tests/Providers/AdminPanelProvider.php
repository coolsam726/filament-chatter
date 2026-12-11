<?php

declare(strict_types=1);

namespace Coolsam\Chatter\Tests\Providers;

use Filament\Panel;
use Filament\PanelProvider;
use Coolsam\Chatter\ChatterPlugin;
use Coolsam\Chatter\Tests\Resources\OrderResource;
use Coolsam\Chatter\Tests\Resources\TicketResource;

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
