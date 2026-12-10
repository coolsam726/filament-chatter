<?php

declare(strict_types=1);

namespace FilamentChatter\Filament\Resources\ActivityTypes\Pages;

use Filament\Resources\Pages\ListRecords;
use FilamentChatter\Filament\Resources\ActivityTypes\ActivityTypeResource;

class ListActivityTypes extends ListRecords
{
    protected static string $resource = ActivityTypeResource::class;
}
