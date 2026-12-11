<?php

declare(strict_types=1);

namespace Coolsam\Chatter\Filament\Resources\ActivityTypes\Pages;

use Filament\Resources\Pages\ListRecords;
use Coolsam\Chatter\Filament\Resources\ActivityTypes\ActivityTypeResource;

class ListActivityTypes extends ListRecords
{
    protected static string $resource = ActivityTypeResource::class;
}
