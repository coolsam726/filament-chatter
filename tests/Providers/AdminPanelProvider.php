<?php

declare(strict_types=1);

namespace Coolsam\Chatter\Tests\Providers;

use Coolsam\Chatter\ChatterPlugin;
use Coolsam\Chatter\Tests\Resources\OrderResource;
use Coolsam\Chatter\Tests\Resources\TicketResource;
use Filament\Panel;
use Filament\PanelProvider;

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
