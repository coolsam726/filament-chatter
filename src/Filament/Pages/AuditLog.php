<?php

declare(strict_types=1);

namespace Coolsam\Chatter\Filament\Pages;

use Coolsam\Chatter\Chatter\Chatter;
use Coolsam\Chatter\Chatter\ChatterRegistry;
use Coolsam\Chatter\Models\Message;
use Coolsam\Chatter\Support\ActorRef;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class AuditLog extends Page implements HasTable
{
    use InteractsWithTable;

    protected static bool $isDiscovered = false;

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentList;

    protected static ?int $navigationSort = 11;

    protected string $view = 'chatter::pages.audit-log';

    public static function getNavigationGroup(): string|\UnitEnum|null
    {
        return __('filament-chatter::chatter.navigation.group');
    }

    public static function getNavigationLabel(): string
    {
        return __('filament-chatter::chatter.navigation.audit_log');
    }

    public function getTitle(): string|Htmlable
    {
        return __('filament-chatter::chatter.navigation.audit_log');
    }

    /**
     * Visible to any authenticated panel user. Restrict further with a policy
     * or by overriding this method in a host app subclass if needed.
     */
    public static function canAccess(): bool
    {
        return auth()->check();
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(fn (): Builder => Message::query()
                ->with(['author', 'subject', 'subtype', 'trackingValues', 'activity.type'])
                ->latest('created_at'))
            ->columns([
                TextColumn::make('created_at')
                    ->label(__('filament-chatter::chatter.audit.when'))
                    ->dateTime()
                    ->sortable(),
                TextColumn::make('actor')
                    ->label(__('filament-chatter::chatter.audit.actor'))
                    ->state(fn (Message $record): string => $record->authorName()),
                TextColumn::make('event_type')
                    ->label(__('filament-chatter::chatter.audit.type'))
                    ->badge()
                    ->state(fn (Message $record): string => $this->eventType($record)),
                TextColumn::make('subject')
                    ->label(__('filament-chatter::chatter.audit.subject'))
                    ->state(fn (Message $record): string => $this->subjectLabel($record))
                    ->description(fn (Message $record): ?string => $this->subjectMeta($record))
                    ->url(fn (Message $record): ?string => $this->subjectUrl($record)),
                TextColumn::make('summary')
                    ->label(__('filament-chatter::chatter.audit.summary'))
                    ->state(fn (Message $record): string => $this->summary($record))
                    ->wrap()
                    ->limit(120),
            ])
            ->filters([
                SelectFilter::make('model')
                    ->label(__('filament-chatter::chatter.audit.filter_model'))
                    ->options(fn (): array => $this->modelOptions())
                    ->query(function (Builder $query, array $data): void {
                        $value = $data['value'] ?? null;

                        if (filled($value)) {
                            $query->where('subject_type', $value);
                        }
                    }),
                SelectFilter::make('actor')
                    ->label(__('filament-chatter::chatter.audit.filter_actor'))
                    ->options(fn (): array => $this->actorOptions())
                    ->searchable()
                    ->query(function (Builder $query, array $data): void {
                        $value = $data['value'] ?? null;

                        if (! filled($value) || ! str_contains((string) $value, '|')) {
                            return;
                        }

                        [$type, $id] = explode('|', (string) $value, 2);
                        $query->where('author_type', $type)->where('author_id', $id);
                    }),
                SelectFilter::make('type')
                    ->label(__('filament-chatter::chatter.audit.filter_type'))
                    ->options(fn (): array => $this->typeOptions())
                    ->query(function (Builder $query, array $data): void {
                        $value = $data['value'] ?? null;

                        if (! filled($value)) {
                            return;
                        }

                        if ($value === 'activity') {
                            $query->where(function (Builder $inner): void {
                                $inner->whereHas('activity')
                                    ->orWhere(function (Builder $system): void {
                                        $system->where('kind', 'system')
                                            ->whereHas('subtype', fn (Builder $subtype): Builder => $subtype->where('key', 'activities'));
                                    });
                            });

                            return;
                        }

                        if ($value === 'system') {
                            $query->where('kind', 'system')
                                ->whereDoesntHave('activity')
                                ->where(function (Builder $inner): void {
                                    $inner->whereDoesntHave('subtype')
                                        ->orWhereHas('subtype', fn (Builder $subtype): Builder => $subtype->where('key', '!=', 'activities'));
                                });

                            return;
                        }

                        $query->where('kind', $value);
                    }),
            ])
            ->defaultSort('created_at', 'desc');
    }

    protected function eventType(Message $message): string
    {
        if ($message->activity !== null
            || ($message->kind === 'system' && $message->subtype?->key === 'activities')) {
            return 'activity';
        }

        return (string) $message->kind;
    }

    protected function subjectLabel(Message $message): string
    {
        $subject = $message->subject;

        if ($subject instanceof Model) {
            return Chatter::recordLabel($subject);
        }

        return class_basename((string) $message->subject_type).' #'.$message->subject_id;
    }

    protected function subjectMeta(Message $message): ?string
    {
        $type = (string) $message->subject_type;

        if ($type === '') {
            return null;
        }

        return class_basename($type).' #'.$message->subject_id;
    }

    protected function subjectUrl(Message $message): ?string
    {
        $subject = $message->subject;

        if (! $subject instanceof Model) {
            return null;
        }

        $resource = ChatterRegistry::resource($subject);

        if ($resource === null || ! method_exists($resource, 'getUrl')) {
            return null;
        }

        try {
            return $resource::getUrl('edit', ['record' => $subject]);
        } catch (\Throwable) {
            try {
                return $resource::getUrl('view', ['record' => $subject]);
            } catch (\Throwable) {
                return null;
            }
        }
    }

    protected function summary(Message $message): string
    {
        $activity = $message->activityEvent();

        if ($activity !== null) {
            $parts = array_filter([
                $activity['type'],
                $activity['showSummary'] ? $activity['summary'] : null,
                $activity['showFeedback'] ? $activity['feedback'] : null,
            ]);

            return implode(' — ', $parts);
        }

        if ($message->kind === 'system') {
            return $message->historyVerb();
        }

        $body = trim(html_entity_decode(strip_tags((string) $message->body)));
        $body = preg_replace('/\s+/u', ' ', $body) ?? $body;

        if ($body !== '') {
            return Str::limit($body, 160);
        }

        if (filled($message->mail_subject)) {
            return (string) $message->mail_subject;
        }

        if (filled($message->record_label)) {
            return (string) $message->record_label;
        }

        return ucfirst((string) $message->kind);
    }

    /**
     * @return array<string, string>
     */
    protected function modelOptions(): array
    {
        return Message::query()
            ->whereNotNull('subject_type')
            ->distinct()
            ->orderBy('subject_type')
            ->pluck('subject_type')
            ->mapWithKeys(fn (string $type): array => [$type => class_basename($type)])
            ->all();
    }

    /**
     * @return array<string, string>
     */
    protected function actorOptions(): array
    {
        return Message::query()
            ->whereNotNull('author_id')
            ->whereNotNull('author_type')
            ->with('author')
            ->latest('created_at')
            ->limit(500)
            ->get(['author_type', 'author_id'])
            ->unique(fn (Message $message): string => $message->author_type.'|'.$message->author_id)
            ->mapWithKeys(function (Message $message): array {
                $key = $message->author_type.'|'.$message->author_id;
                $author = $message->author;

                $label = $author instanceof Model
                    ? ActorRef::name($author)
                    : $message->authorName();

                return [$key => $label];
            })
            ->sort()
            ->all();
    }

    /**
     * @return array<string, string>
     */
    protected function typeOptions(): array
    {
        $kinds = Message::query()
            ->whereNotNull('kind')
            ->distinct()
            ->orderBy('kind')
            ->pluck('kind')
            ->reject(fn (string $kind): bool => $kind === 'system')
            ->mapWithKeys(fn (string $kind): array => [$kind => ucfirst($kind)])
            ->all();

        return [
            ...$kinds,
            'system' => __('filament-chatter::chatter.audit.type_system'),
            'activity' => __('filament-chatter::chatter.audit.type_activity'),
        ];
    }
}
