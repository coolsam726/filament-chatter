<?php

declare(strict_types=1);

namespace Coolsam\Chatter\Tests\Resources\Pages;

use Filament\Resources\Pages\ListRecords;
use Coolsam\Chatter\Tests\Resources\TicketResource;

class ListTickets extends ListRecords
{
    protected static string $resource = TicketResource::class;
}
