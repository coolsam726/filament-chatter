<?php

declare(strict_types=1);

namespace Coolsam\Chatter\Filament\Resources\CannedResponses;

use Coolsam\Chatter\Filament\Resources\CannedResponses\Pages\ListCannedResponses;
use Coolsam\Chatter\Models\CannedResponse;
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

class CannedResponseResource extends Resource
{
    protected static bool $isScopedToTenant = false;

    protected static ?string $model = CannedResponse::class;

    protected static bool $isDiscovered = false;

    public static function getNavigationGroup(): string|\UnitEnum|null
    {
        return __('filament-chatter::chatter.navigation.group');
    }

    public static function getNavigationLabel(): string
    {
        return __('filament-chatter::chatter.navigation.canned_responses');
    }

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedChatBubbleLeftRight;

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
