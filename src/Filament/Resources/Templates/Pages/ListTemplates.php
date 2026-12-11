<?php

declare(strict_types=1);

namespace Coolsam\Chatter\Filament\Resources\Templates\Pages;

use Filament\Resources\Pages\ListRecords;
use Coolsam\Chatter\Filament\Resources\Templates\TemplateResource;

class ListTemplates extends ListRecords
{
    protected static string $resource = TemplateResource::class;
}
