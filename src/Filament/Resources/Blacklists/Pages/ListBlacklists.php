<?php

declare(strict_types=1);

namespace Coolsam\Chatter\Filament\Resources\Blacklists\Pages;

use Filament\Resources\Pages\ListRecords;
use Coolsam\Chatter\Filament\Resources\Blacklists\BlacklistResource;

class ListBlacklists extends ListRecords
{
    protected static string $resource = BlacklistResource::class;
}
