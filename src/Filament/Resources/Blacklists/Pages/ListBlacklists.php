<?php

declare(strict_types=1);

namespace FilamentChatter\Filament\Resources\Blacklists\Pages;

use Filament\Resources\Pages\ListRecords;
use FilamentChatter\Filament\Resources\Blacklists\BlacklistResource;

class ListBlacklists extends ListRecords
{
    protected static string $resource = BlacklistResource::class;
}
