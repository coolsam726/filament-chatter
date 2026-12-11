<?php

declare(strict_types=1);

namespace Coolsam\Chatter\Tests\Resources\Pages;

use Coolsam\Chatter\Tests\Resources\OrderResource;
use Filament\Resources\Pages\ListRecords;

class ListOrders extends ListRecords
{
    protected static string $resource = OrderResource::class;
}
