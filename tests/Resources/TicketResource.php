<?php

declare(strict_types=1);

namespace Coolsam\Chatter\Tests\Resources;

use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Coolsam\Chatter\Resources\Concerns\HasChatter;
use Coolsam\Chatter\Tests\Models\Ticket;
use Coolsam\Chatter\Tests\Resources\Pages\ListTickets;
use Coolsam\Chatter\Tests\Resources\Pages\ViewTicket;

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
