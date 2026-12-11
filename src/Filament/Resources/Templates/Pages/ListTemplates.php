<?php

declare(strict_types=1);

namespace Coolsam\Chatter\Filament\Resources\Templates\Pages;

use Coolsam\Chatter\Filament\Resources\Templates\TemplateResource;
use Filament\Resources\Pages\ListRecords;

class ListTemplates extends ListRecords
{
    protected static string $resource = TemplateResource::class;
}
