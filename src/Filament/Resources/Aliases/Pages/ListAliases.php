<?php

declare(strict_types=1);

namespace Coolsam\Chatter\Filament\Resources\Aliases\Pages;

use Filament\Resources\Pages\ListRecords;
use Coolsam\Chatter\Filament\Resources\Aliases\AliasResource;

class ListAliases extends ListRecords
{
    protected static string $resource = AliasResource::class;
}
