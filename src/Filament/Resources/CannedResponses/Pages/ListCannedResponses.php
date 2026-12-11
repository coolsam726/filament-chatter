<?php

declare(strict_types=1);

namespace Coolsam\Chatter\Filament\Resources\CannedResponses\Pages;

use Coolsam\Chatter\Filament\Resources\CannedResponses\CannedResponseResource;
use Filament\Resources\Pages\ListRecords;

class ListCannedResponses extends ListRecords
{
    protected static string $resource = CannedResponseResource::class;
}
