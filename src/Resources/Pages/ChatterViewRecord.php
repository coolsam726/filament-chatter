<?php

declare(strict_types=1);

namespace Coolsam\Chatter\Resources\Pages;

use Filament\Resources\Pages\ViewRecord;

class ChatterViewRecord extends ViewRecord
{
    use HasChatterPanel;

    protected string $view = 'chatter::pages.record';
}
