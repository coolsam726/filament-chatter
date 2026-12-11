<?php

declare(strict_types=1);

namespace Coolsam\Chatter\Tests\Resources\Pages;

use Coolsam\Chatter\Tests\Resources\TicketResource;
use Filament\Resources\Pages\ListRecords;

class ListTickets extends ListRecords
{
    protected static string $resource = TicketResource::class;
}
