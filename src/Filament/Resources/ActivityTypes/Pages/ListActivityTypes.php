<?php

declare(strict_types=1);

namespace Coolsam\Chatter\Filament\Resources\ActivityTypes\Pages;

use Coolsam\Chatter\Filament\Resources\ActivityTypes\ActivityTypeResource;
use Filament\Resources\Pages\ListRecords;

class ListActivityTypes extends ListRecords
{
    protected static string $resource = ActivityTypeResource::class;
}
