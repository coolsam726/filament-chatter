<?php

declare(strict_types=1);

namespace Coolsam\Chatter\Tests\Resources\Pages;

use Coolsam\Chatter\Resources\Pages\ChatterViewRecord;
use Coolsam\Chatter\Tests\Resources\TicketResource;
use Filament\Actions\Action;

class ViewTicket extends ChatterViewRecord
{
    protected static string $resource = TicketResource::class;

    /**
     * @return array<int, Action>
     */
    protected function getHeaderActions(): array
    {
        return [
            ...parent::getHeaderActions(),
            Action::make('layoutProbe')->label('Probe'),
        ];
    }
}
