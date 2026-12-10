<?php

declare(strict_types=1);

namespace FilamentChatter\Filament\Resources\Blacklists;

use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use FilamentChatter\Filament\Resources\Blacklists\Pages\ListBlacklists;
use FilamentChatter\Models\Blacklist;

class BlacklistResource extends Resource
{
    protected static ?string $model = Blacklist::class;

    protected static bool $isDiscovered = false;

    protected static string | \BackedEnum | null $navigationIcon = Heroicon::OutlinedNoSymbol;

    protected static string | \UnitEnum | null $navigationGroup = 'Chatter';

    protected static ?string $navigationLabel = 'Blacklist';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('email')->email()->required(),
            TextInput::make('reason'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('email')->searchable(),
                TextColumn::make('reason'),
            ])
            ->headerActions([CreateAction::make()])
            ->recordActions([EditAction::make(), DeleteAction::make()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListBlacklists::route('/'),
        ];
    }
}
