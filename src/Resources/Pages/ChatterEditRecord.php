<?php

declare(strict_types=1);

namespace Coolsam\Chatter\Resources\Pages;

use Filament\Resources\Pages\EditRecord;

class ChatterEditRecord extends EditRecord
{
    use HasChatterPanel;

    protected string $view = 'chatter::pages.record';
}
