<?php

declare(strict_types=1);

namespace Coolsam\Chatter\Filament\Resources\Aliases\Pages;

use Coolsam\Chatter\Filament\Resources\Aliases\AliasResource;
use Filament\Resources\Pages\ListRecords;

class ListAliases extends ListRecords
{
    protected static string $resource = AliasResource::class;
}
