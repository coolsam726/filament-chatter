<?php

declare(strict_types=1);

namespace FilamentChatter\Filament\Resources\CannedResponses\Pages;

use Filament\Resources\Pages\ListRecords;
use FilamentChatter\Filament\Resources\CannedResponses\CannedResponseResource;

class ListCannedResponses extends ListRecords
{
    protected static string $resource = CannedResponseResource::class;
}
