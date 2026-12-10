<?php

declare(strict_types=1);

namespace FilamentChatter\Filament\Resources\CannedResponses;

use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use FilamentChatter\Filament\Resources\CannedResponses\Pages\ListCannedResponses;
use FilamentChatter\Models\CannedResponse;

class CannedResponseResource extends Resource
{
    protected static ?string $model = CannedResponse::class;

    protected static bool $isDiscovered = false;

    protected static string | \BackedEnum | null $navigationIcon = Heroicon::OutlinedChatBubbleLeftRight;

    protected static string | \UnitEnum | null $navigationGroup = 'Chatter';

    protected static ?string $navigationLabel = 'Canned responses';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('shortcut')->required(),
            Textarea::make('body')->required(),
            TextInput::make('subject_type')->default(''),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('shortcut')->searchable(),
                TextColumn::make('subject_type'),
            ])
            ->headerActions([CreateAction::make()])
            ->recordActions([EditAction::make(), DeleteAction::make()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListCannedResponses::route('/'),
        ];
    }
}
