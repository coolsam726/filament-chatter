<?php

declare(strict_types=1);

namespace FilamentChatter\Filament\Resources\Templates\Pages;

use Filament\Resources\Pages\ListRecords;
use FilamentChatter\Filament\Resources\Templates\TemplateResource;

class ListTemplates extends ListRecords
{
    protected static string $resource = TemplateResource::class;
}
