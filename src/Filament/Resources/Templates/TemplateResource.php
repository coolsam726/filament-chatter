<?php

declare(strict_types=1);

namespace Coolsam\Chatter\Filament\Resources\Templates;

use Coolsam\Chatter\Filament\Resources\Templates\Pages\ListTemplates;
use Coolsam\Chatter\Models\Template;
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

class TemplateResource extends Resource
{
    protected static bool $isScopedToTenant = false;

    protected static ?string $model = Template::class;

    protected static bool $isDiscovered = false;

    public static function getNavigationGroup(): string|\UnitEnum|null
    {
        return __('filament-chatter::chatter.navigation.group');
    }

    public static function getNavigationLabel(): string
    {
        return __('filament-chatter::chatter.navigation.templates');
    }

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedEnvelope;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')->required(),
            TextInput::make('key')->required(),
            TextInput::make('subject_type')->default(''),
            TextInput::make('mail_subject'),
            Textarea::make('body')->rows(8)->helperText(__('filament-chatter::chatter.helpers.template_body')),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->searchable(),
                TextColumn::make('key'),
                TextColumn::make('subject_type'),
            ])
            ->headerActions([CreateAction::make()])
            ->recordActions([EditAction::make(), DeleteAction::make()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListTemplates::route('/'),
        ];
    }
}
