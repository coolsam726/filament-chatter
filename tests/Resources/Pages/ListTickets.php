<?php

declare(strict_types=1);

namespace FilamentChatter\Tests\Resources\Pages;

use Filament\Resources\Pages\ListRecords;
use FilamentChatter\Tests\Resources\TicketResource;

class ListTickets extends ListRecords
{
    protected static string $resource = TicketResource::class;
}
