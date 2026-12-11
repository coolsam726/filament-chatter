<?php

declare(strict_types=1);

namespace FilamentChatter\Tests\Resources\Pages;

use FilamentChatter\Resources\Pages\ChatterViewRecord;
use FilamentChatter\Tests\Resources\TicketResource;

class ViewTicket extends ChatterViewRecord
{
    protected static string $resource = TicketResource::class;
}
