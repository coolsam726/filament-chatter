<?php

declare(strict_types=1);

namespace Coolsam\Chatter\Filament\Resources\Blacklists;

use Coolsam\Chatter\Filament\Resources\Blacklists\Pages\ListBlacklists;
use Coolsam\Chatter\Models\Blacklist;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class BlacklistResource extends Resource
{
    protected static bool $isScopedToTenant = false;

    protected static ?string $model = Blacklist::class;

    protected static bool $isDiscovered = false;

    public static function getNavigationGroup(): string|\UnitEnum|null
    {
        return __('filament-chatter::chatter.navigation.group');
    }

    public static function getNavigationLabel(): string
    {
        return __('filament-chatter::chatter.navigation.blacklist');
    }

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedNoSymbol;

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
