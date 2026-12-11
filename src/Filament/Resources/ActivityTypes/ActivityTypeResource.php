<?php

declare(strict_types=1);

namespace Coolsam\Chatter\Filament\Resources\ActivityTypes;

use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Coolsam\Chatter\Filament\Resources\ActivityTypes\Pages\ListActivityTypes;
use Coolsam\Chatter\Models\ActivityType;

class ActivityTypeResource extends Resource
{
    protected static ?string $model = ActivityType::class;

    protected static bool $isDiscovered = false;

    protected static string | \BackedEnum | null $navigationIcon = Heroicon::OutlinedClock;

    protected static string | \UnitEnum | null $navigationGroup = 'Chatter';

    protected static ?string $navigationLabel = 'Activity types';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')->required(),
            TextInput::make('key')->required(),
            Select::make('category')->options([
                'todo' => 'To-do',
                'email' => 'Email',
                'call' => 'Call',
                'meeting' => 'Meeting',
                'upload' => 'Upload',
            ])->required(),
            TextInput::make('icon'),
            TextInput::make('delay_count')->numeric()->default(0),
            Select::make('delay_unit')->options([
                'hours' => 'Hours',
                'days' => 'Days',
                'weeks' => 'Weeks',
            ])->default('days'),
            Textarea::make('default_note'),
            TextInput::make('subject_type')->default(''),
            Toggle::make('active')->default(true),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->searchable(),
                TextColumn::make('key'),
                TextColumn::make('category'),
            ])
            ->headerActions([CreateAction::make()])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListActivityTypes::route('/'),
        ];
    }
}
