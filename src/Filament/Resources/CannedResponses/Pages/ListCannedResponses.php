<?php

declare(strict_types=1);

namespace Coolsam\Chatter\Filament\Resources\CannedResponses\Pages;

use Filament\Resources\Pages\ListRecords;
use Coolsam\Chatter\Filament\Resources\CannedResponses\CannedResponseResource;

class ListCannedResponses extends ListRecords
{
    protected static string $resource = CannedResponseResource::class;
}
