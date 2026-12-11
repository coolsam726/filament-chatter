<?php

declare(strict_types=1);

namespace Coolsam\Chatter\Filament\Resources\Blacklists\Pages;

use Coolsam\Chatter\Filament\Resources\Blacklists\BlacklistResource;
use Filament\Resources\Pages\ListRecords;

class ListBlacklists extends ListRecords
{
    protected static string $resource = BlacklistResource::class;
}
