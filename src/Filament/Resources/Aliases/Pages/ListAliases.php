<?php

declare(strict_types=1);

namespace FilamentChatter\Filament\Resources\Aliases\Pages;

use Filament\Resources\Pages\ListRecords;
use FilamentChatter\Filament\Resources\Aliases\AliasResource;

class ListAliases extends ListRecords
{
    protected static string $resource = AliasResource::class;
}
