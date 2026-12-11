<?php

declare(strict_types=1);

namespace FilamentChatter\Tests\Resources;

use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use FilamentChatter\Resources\Concerns\HasChatter;
use FilamentChatter\Tests\Models\Ticket;
use FilamentChatter\Tests\Resources\Pages\ListTickets;
use FilamentChatter\Tests\Resources\Pages\ViewTicket;

class TicketResource extends Resource
{
    use HasChatter;

    protected static ?string $model = Ticket::class;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name'),
        ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListTickets::route('/'),
            'view' => ViewTicket::route('/{record}'),
        ];
    }
}
