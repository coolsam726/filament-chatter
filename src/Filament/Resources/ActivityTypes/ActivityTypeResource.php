<?php

declare(strict_types=1);

namespace Coolsam\Chatter\Filament\Resources\ActivityTypes;

use Coolsam\Chatter\Filament\Resources\ActivityTypes\Pages\ListActivityTypes;
use Coolsam\Chatter\Models\ActivityType;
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

class ActivityTypeResource extends Resource
{
    protected static bool $isScopedToTenant = false;

    protected static ?string $model = ActivityType::class;

    protected static bool $isDiscovered = false;

    public static function getNavigationGroup(): string|\UnitEnum|null
    {
        return __('filament-chatter::chatter.navigation.group');
    }

    public static function getNavigationLabel(): string
    {
        return __('filament-chatter::chatter.navigation.activity_types');
    }

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedClock;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')->required(),
            TextInput::make('key')->required(),
            Select::make('category')->options([
                'todo' => __('filament-chatter::chatter.activity_types.todo'),
                'email' => __('filament-chatter::chatter.activity_types.email'),
                'call' => __('filament-chatter::chatter.activity_types.call'),
                'meeting' => __('filament-chatter::chatter.activity_types.meeting'),
                'upload' => __('filament-chatter::chatter.activity_types.upload'),
            ])->required(),
            TextInput::make('icon'),
            TextInput::make('delay_count')->numeric()->default(0),
            Select::make('delay_unit')->options([
                'hours' => __('filament-chatter::chatter.delay_units.hours'),
                'days' => __('filament-chatter::chatter.delay_units.days'),
                'weeks' => __('filament-chatter::chatter.delay_units.weeks'),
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
