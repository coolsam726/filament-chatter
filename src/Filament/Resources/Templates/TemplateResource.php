<?php

declare(strict_types=1);

namespace Coolsam\Chatter\Filament\Resources\Templates;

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
use Coolsam\Chatter\Filament\Resources\Templates\Pages\ListTemplates;
use Coolsam\Chatter\Models\Template;

class TemplateResource extends Resource
{
    protected static ?string $model = Template::class;

    protected static bool $isDiscovered = false;

    protected static string | \BackedEnum | null $navigationIcon = Heroicon::OutlinedEnvelope;

    protected static string | \UnitEnum | null $navigationGroup = 'Chatter';

    protected static ?string $navigationLabel = 'Templates';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')->required(),
            TextInput::make('key')->required(),
            TextInput::make('subject_type')->default(''),
            TextInput::make('mail_subject'),
            Textarea::make('body')->rows(8)->helperText('Use {{ $record->name }} for record fields.'),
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
