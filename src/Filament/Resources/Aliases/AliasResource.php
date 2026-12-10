<?php

declare(strict_types=1);

namespace FilamentChatter\Filament\Resources\Aliases;

use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use FilamentChatter\Filament\Resources\Aliases\Pages\ListAliases;
use FilamentChatter\Models\Alias;

class AliasResource extends Resource
{
    protected static ?string $model = Alias::class;

    protected static bool $isDiscovered = false;

    protected static string | \BackedEnum | null $navigationIcon = Heroicon::OutlinedAtSymbol;

    protected static string | \UnitEnum | null $navigationGroup = 'Chatter';

    protected static ?string $navigationLabel = 'Aliases';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('local_part')->required(),
            TextInput::make('target_subject_type')->required()->helperText('Model created for a new thread.'),
            TextInput::make('subject_type'),
            TextInput::make('subject_id')->numeric(),
            Select::make('policy')->options([
                'everyone' => 'Everyone',
                'contacts' => 'Known contacts',
                'followers' => 'Followers',
            ])->default('everyone'),
            Textarea::make('alias_defaults')->formatStateUsing(fn ($state) => is_array($state) ? json_encode($state) : $state),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('local_part')->searchable(),
                TextColumn::make('target_subject_type'),
                TextColumn::make('policy'),
            ])
            ->headerActions([CreateAction::make()])
            ->recordActions([EditAction::make(), DeleteAction::make()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListAliases::route('/'),
        ];
    }
}
