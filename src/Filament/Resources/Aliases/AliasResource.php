<?php

declare(strict_types=1);

namespace Coolsam\Chatter\Filament\Resources\Aliases;

use Coolsam\Chatter\Filament\Resources\Aliases\Pages\ListAliases;
use Coolsam\Chatter\Models\Alias;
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

class AliasResource extends Resource
{
    protected static bool $isScopedToTenant = false;

    protected static ?string $model = Alias::class;

    protected static bool $isDiscovered = false;

    public static function getNavigationGroup(): string|\UnitEnum|null
    {
        return __('filament-chatter::chatter.navigation.group');
    }

    public static function getNavigationLabel(): string
    {
        return __('filament-chatter::chatter.navigation.aliases');
    }

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedAtSymbol;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('local_part')->required(),
            TextInput::make('target_subject_type')->required()->helperText(__('filament-chatter::chatter.helpers.alias_target')),
            TextInput::make('subject_type'),
            TextInput::make('subject_id')->numeric(),
            Select::make('policy')->options([
                'everyone' => __('filament-chatter::chatter.alias_policies.everyone'),
                'contacts' => __('filament-chatter::chatter.alias_policies.contacts'),
                'followers' => __('filament-chatter::chatter.alias_policies.followers'),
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
