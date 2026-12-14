<?php

declare(strict_types=1);

namespace Coolsam\Chatter\Livewire\Concerns;

use Coolsam\Chatter\Models\ActivityType;
use Coolsam\Chatter\Models\Follower;
use Coolsam\Chatter\Models\Message;
use Coolsam\Chatter\Services\ChatterAuthorizer;
use Coolsam\Chatter\Services\ChatterService;
use Coolsam\Chatter\Support\ActorRef;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\RichEditor\RichContentRenderer;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\ToggleButtons;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Components\View as SchemaView;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

trait HasChatterActions
{
    public function externalAction(): Action
    {
        return Action::make('external')
            ->label('External')
            ->slideOver()
            ->modalWidth(Width::TwoExtraLarge)
            ->modalHeading('External message')
            ->modalSubmitActionLabel('Send')
            ->visible(fn (): bool => $this->canUseComposer())
            ->extraAttributes(['class' => 'fc-action-mode is-external'], merge: true)
            ->extraModalWindowAttributes(['class' => 'fc-slideover is-external'], merge: true)
            ->fillForm(function (array $arguments): array {
                $body = '';
                $recipients = $this->followerRecipientOptions(keysOnly: true);

                if (isset($arguments['replyTo'])) {
                    $message = Message::query()->forSubject($this->record())->find($arguments['replyTo']);

                    if ($message instanceof Message) {
                        $body = '<blockquote>'.e(trim(strip_tags((string) $message->body))).'</blockquote>';
                    }
                }

                if (isset($arguments['forwardId'])) {
                    $message = Message::query()->forSubject($this->record())->find($arguments['forwardId']);

                    if ($message instanceof Message) {
                        $body = (string) $message->body;
                    }
                }

                return [
                    'recipients' => $recipients,
                    'body' => $body,
                    'attachments' => [],
                ];
            })
            ->schema([
                Select::make('recipients')
                    ->label('Recipients')
                    ->multiple()
                    ->searchable()
                    ->options(fn (): array => $this->followerRecipientOptions())
                    ->helperText('Followers who will be emailed through the existing notification path.'),
                RichEditor::make('body')
                    ->label('Message')
                    ->required()
                    ->columnSpanFull(),
                FileUpload::make('attachments')
                    ->label('Attachments')
                    ->multiple()
                    ->storeFiles(false)
                    ->previewable()
                    ->openable()
                    ->downloadable()
                    ->columnSpanFull(),
            ])
            ->action(function (array $data): void {
                $this->postFromAction('external', $data);
            });
    }

    public function internalAction(): Action
    {
        return Action::make('internal')
            ->label('Internal')
            ->slideOver()
            ->modalWidth(Width::TwoExtraLarge)
            ->modalHeading('Internal message')
            ->modalSubmitActionLabel('Send')
            ->visible(fn (): bool => $this->canUseInternalComposer())
            ->extraAttributes(['class' => 'fc-action-mode is-internal'], merge: true)
            ->extraModalWindowAttributes(['class' => 'fc-slideover is-internal'], merge: true)
            ->fillForm([
                'body' => '',
                'attachments' => [],
            ])
            ->schema([
                RichEditor::make('body')
                    ->label('Message')
                    ->required()
                    ->helperText('This is internal. It is not emailed.')
                    ->columnSpanFull(),
                FileUpload::make('attachments')
                    ->label('Attachments')
                    ->multiple()
                    ->storeFiles(false)
                    ->previewable()
                    ->openable()
                    ->downloadable()
                    ->columnSpanFull(),
            ])
            ->action(function (array $data): void {
                $this->postFromAction('internal', $data);
            });
    }

    public function noteAction(): Action
    {
        return Action::make('note')
            ->label('Note')
            ->slideOver()
            ->modalWidth(Width::TwoExtraLarge)
            ->modalHeading('Log a note')
            ->modalSubmitActionLabel('Log')
            ->visible(fn (): bool => $this->canUseInternalComposer())
            ->extraAttributes(['class' => 'fc-action-mode is-note'], merge: true)
            ->extraModalWindowAttributes(['class' => 'fc-slideover is-note'], merge: true)
            ->fillForm([
                'body' => '',
                'attachments' => [],
            ])
            ->schema([
                RichEditor::make('body')
                    ->label('Note')
                    ->required()
                    ->columnSpanFull(),
                FileUpload::make('attachments')
                    ->label('Attachments')
                    ->multiple()
                    ->storeFiles(false)
                    ->previewable()
                    ->openable()
                    ->downloadable()
                    ->columnSpanFull(),
            ])
            ->action(function (array $data): void {
                $this->postFromAction('note', $data);
            });
    }

    public function activityAction(): Action
    {
        return Action::make('activity')
            ->label('Activity')
            ->slideOver()
            ->modalWidth(Width::Large)
            ->modalHeading('Schedule Activity')
            ->modalSubmitActionLabel('Save')
            ->visible(fn (): bool => ! $this->portal)
            ->extraAttributes(['class' => 'fc-action-mode'], merge: true)
            ->extraModalWindowAttributes(['class' => 'fc-slideover is-activity'], merge: true)
            ->fillForm(function (): array {
                $user = auth()->user();
                $type = ActivityType::findFor('todo', $this->subjectType);

                return [
                    'type' => 'todo',
                    'summary' => $type instanceof ActivityType ? (string) $type->name : 'To-do',
                    'due' => null,
                    'assignee' => $user instanceof Model
                        ? $user->getMorphClass().'|'.$user->getKey()
                        : null,
                    'note' => '',
                ];
            })
            ->schema([
                ToggleButtons::make('type')
                    ->label('Type')
                    ->required()
                    ->options(fn (): array => $this->activityTypeOptions())
                    ->icons(fn (): array => $this->activityTypeIcons())
                    ->inline()
                    ->grouped()
                    ->live()
                    ->afterStateUpdated(function (?string $state, Set $set, Get $get): void {
                        $type = ActivityType::findFor((string) $state, $this->subjectType);
                        $summary = trim((string) $get('summary'));
                        $typeNames = array_values($this->activityTypeOptions());

                        if ($summary === '' || in_array($summary, $typeNames, true)) {
                            $set('summary', $type instanceof ActivityType ? (string) $type->name : '');
                        }
                    }),
                TextInput::make('summary')
                    ->label('Summary')
                    ->required()
                    ->maxLength(255),
                DatePicker::make('due')
                    ->label('Due date')
                    ->native(false),
                Select::make('assignee')
                    ->label('Assigned to')
                    ->required()
                    ->options(fn (): array => $this->assigneeOptions())
                    ->searchable(),
                Textarea::make('note')
                    ->label('Note')
                    ->rows(4)
                    ->helperText('Plain text: activity notes are stored as text, not rich HTML.'),
            ])
            ->extraModalFooterActions(fn (Action $action): array => [
                $action->makeModalSubmitAction('markDone', arguments: ['complete' => true])
                    ->label('Mark Done')
                    ->color('gray'),
            ])
            ->action(function (array $data, array $arguments): void {
                $assignee = null;

                if (filled($data['assignee'] ?? null) && is_string($data['assignee']) && str_contains($data['assignee'], '|')) {
                    [$type, $id] = explode('|', $data['assignee'], 2);
                    $assignee = ActorRef::find(['type' => $type, 'id' => $id]);
                }

                app(ChatterService::class)->scheduleActivity(
                    $this->record(),
                    (string) ($data['type'] ?? 'todo'),
                    due: $data['due'] ?? null,
                    assignee: $assignee instanceof Model ? $assignee : null,
                    summary: (string) ($data['summary'] ?? ''),
                    note: filled($data['note'] ?? null) ? (string) $data['note'] : null,
                    complete: (bool) ($arguments['complete'] ?? false),
                );

                $this->dispatch('chatter-updated', reason: 'post');
            });
    }

    public function editMessageAction(): Action
    {
        return Action::make('editMessage')
            ->label('Edit')
            ->slideOver()
            ->modalWidth(Width::TwoExtraLarge)
            ->modalHeading('Edit message')
            ->modalSubmitActionLabel('Save')
            ->extraModalWindowAttributes(['class' => 'fc-slideover is-edit'], merge: true)
            ->fillForm(function (array $arguments): array {
                $message = Message::query()->forSubject($this->record())->find($arguments['messageId'] ?? null);

                return [
                    'body' => $message instanceof Message ? (string) $message->body : '',
                ];
            })
            ->schema([
                RichEditor::make('body')
                    ->label('Message')
                    ->required()
                    ->columnSpanFull(),
            ])
            ->action(function (array $data, array $arguments): void {
                $message = Message::query()->forSubject($this->record())->findOrFail($arguments['messageId'] ?? null);
                abort_unless(app(ChatterAuthorizer::class)->canEditMessage(auth()->user(), $message), 403);
                app(ChatterService::class)->editMessage($message, $this->richBodyToHtml($data['body'] ?? ''));
                $this->editingId = null;
                $this->editBody = '';
                $this->dispatch('chatter-updated', reason: 'post');
            });
    }

    public function completeWithNoteAction(): Action
    {
        return Action::make('completeWithNote')
            ->label('Complete with note')
            ->slideOver()
            ->modalWidth(Width::Large)
            ->modalHeading('Mark activity done')
            ->modalSubmitActionLabel('Mark done')
            ->extraModalWindowAttributes(['class' => 'fc-slideover is-activity'], merge: true)
            ->fillForm([
                'feedback' => '',
                'attachments' => [],
            ])
            ->schema([
                Textarea::make('feedback')
                    ->label('Feedback')
                    ->rows(4)
                    ->helperText('Optional note stored on the completed activity.'),
                FileUpload::make('attachments')
                    ->label('Attachments')
                    ->multiple()
                    ->storeFiles(false)
                    ->previewable()
                    ->openable()
                    ->downloadable()
                    ->columnSpanFull(),
            ])
            ->action(function (array $data, array $arguments): void {
                $activityId = (int) ($arguments['activityId'] ?? 0);
                $this->uploads = $this->normalizeUploads($data['attachments'] ?? []);
                $this->complete($activityId, filled($data['feedback'] ?? null) ? (string) $data['feedback'] : null);
                $this->dispatch('chatter-updated', reason: 'post');
            });
    }

    public function searchAction(): Action
    {
        return Action::make('search')
            ->label('Search')
            ->icon(Heroicon::MagnifyingGlass)
            ->iconButton()
            ->slideOver()
            ->modalWidth(Width::Large)
            ->modalHeading('Search this thread')
            ->modalSubmitAction(false)
            ->modalCancelActionLabel('Close')
            ->extraAttributes(['class' => 'fc-action-tool'], merge: true)
            ->fillForm([
                'query' => '',
                'message_id' => null,
            ])
            ->schema([
                TextInput::make('query')
                    ->label('Search')
                    ->placeholder('Search this thread')
                    ->live(debounce: 300),
                Select::make('message_id')
                    ->label('Results')
                    ->placeholder('Choose a message')
                    ->options(function (Get $get): array {
                        $term = trim((string) $get('query'));

                        if ($term === '') {
                            return [];
                        }

                        return $this->threadMessages()
                            ->where('body', 'like', '%'.str_replace(['%', '_'], ['\\%', '\\_'], $term).'%')
                            ->limit(20)
                            ->get()
                            ->mapWithKeys(fn (Message $message): array => [
                                $message->id => Str::limit(trim(strip_tags((string) $message->body)), 80),
                            ])
                            ->all();
                    })
                    ->live()
                    ->afterStateUpdated(function ($state): void {
                        if (blank($state)) {
                            return;
                        }

                        $this->focusMessage((int) $state);
                        $this->unmountAction();
                    }),
            ]);
    }

    public function followersAction(): Action
    {
        return Action::make('followers')
            ->label('Followers')
            ->icon(Heroicon::Users)
            ->iconButton()
            ->badge(fn (): ?string => $this->portal ? null : (string) $this->record()->chatter()->followers()->count())
            ->slideOver()
            ->modalWidth(Width::Large)
            ->modalHeading('Followers')
            ->modalSubmitActionLabel(fn (): string => $this->isFollowing() ? 'Unfollow' : 'Follow')
            ->visible(fn (): bool => ! $this->portal)
            ->extraAttributes(['class' => 'fc-action-tool'], merge: true)
            ->fillForm(fn (): array => [
                'add' => null,
            ])
            ->schema([
                Select::make('add')
                    ->label('Add follower')
                    ->placeholder('Choose someone')
                    ->options(fn (): array => $this->followerAddOptions())
                    ->searchable()
                    ->visible(fn (): bool => app(ChatterAuthorizer::class)->canManageFollowers(auth()->user(), $this->record())),
                SchemaView::make('chatter::actions.followers')
                    ->viewData(fn (): array => [
                        'followerRows' => Follower::query()->forSubject($this->record())->with('actor', 'subtypes')->get(),
                        'subtypes' => $this->subscriptionSubtypes(),
                        'canManage' => app(ChatterAuthorizer::class)->canManageFollowers(auth()->user(), $this->record()),
                    ]),
            ])
            ->action(function (array $data): void {
                if (filled($data['add'] ?? null) && is_string($data['add']) && str_contains($data['add'], '|')) {
                    abort_unless(app(ChatterAuthorizer::class)->canManageFollowers(auth()->user(), $this->record()), 403);
                    [$type, $id] = explode('|', $data['add'], 2);
                    $model = ActorRef::find(['type' => $type, 'id' => $id]);

                    if ($model instanceof Model) {
                        $this->record()->chatter()->subscribe($model);
                        $this->dispatch('chatter-updated', reason: 'follower');

                        return;
                    }
                }

                $this->toggleFollow();
            });
    }

    public function filesAction(): Action
    {
        return Action::make('files')
            ->label('Files')
            ->icon(Heroicon::PaperClip)
            ->iconButton()
            ->badge(fn (): string => (string) $this->files()->count())
            ->slideOver()
            ->modalWidth(Width::TwoExtraLarge)
            ->modalHeading('Files')
            ->modalSubmitActionLabel('Attach files')
            ->extraAttributes(['class' => 'fc-action-tool'], merge: true)
            ->fillForm([
                'uploads' => [],
            ])
            ->schema([
                FileUpload::make('uploads')
                    ->label('Upload')
                    ->multiple()
                    ->storeFiles(false)
                    ->previewable()
                    ->openable()
                    ->downloadable()
                    ->columnSpanFull(),
                SchemaView::make('chatter::actions.files')
                    ->viewData(fn (): array => [
                        'files' => $this->files(),
                    ]),
            ])
            ->action(function (array $data): void {
                foreach ($this->normalizeUploads($data['uploads'] ?? []) as $upload) {
                    $this->record()->chatter()->attach($upload);
                }

                $this->dispatch('chatter-updated', reason: 'attachment');
            });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function postFromAction(string $mode, array $data): void
    {
        $record = $this->record();
        $body = $this->richBodyToHtml($data['body'] ?? '');
        $attachments = $this->normalizeUploads($data['attachments'] ?? []);

        if ($mode === 'note') {
            abort_unless($this->canUseInternalComposer(), 403);
            $record->chatter()->note($body, attachments: $attachments);
        } elseif ($mode === 'internal') {
            abort_unless($this->canUseInternalComposer(), 403);
            $record->chatter()->post(
                $body,
                recipients: $this->internalStaffRecipients(),
                attachments: $attachments,
                kind: 'comment',
                subtype: 'note',
            );
        } else {
            abort_unless($this->canUseComposer(), 403);

            $recipients = [];

            foreach (Arr::wrap($data['recipients'] ?? []) as $value) {
                if (! is_string($value) || ! str_contains($value, '|')) {
                    continue;
                }

                [$type, $id] = explode('|', $value, 2);
                $model = ActorRef::find(['type' => $type, 'id' => $id]);

                if ($model instanceof Model) {
                    $recipients[] = $model;
                }
            }

            $parent = null;

            $record->chatter()->post(
                $body,
                recipients: $recipients,
                attachments: $attachments,
                parent: $parent,
                kind: 'comment',
                authorize: ! $this->portal,
            );
        }

        $this->dispatch('chatter-updated', reason: 'post');
    }

    protected function richBodyToHtml(mixed $body): string
    {
        if (is_array($body)) {
            return RichContentRenderer::make($body)->toHtml();
        }

        return (string) $body;
    }

    /**
     * @return array<int, UploadedFile>
     */
    protected function normalizeUploads(mixed $uploads): array
    {
        $files = [];

        foreach (Arr::wrap($uploads) as $upload) {
            if ($upload instanceof TemporaryUploadedFile || $upload instanceof UploadedFile) {
                $files[] = $upload;
            }
        }

        return $files;
    }

    protected function canUseComposer(): bool
    {
        if ($this->portal) {
            return app(ChatterAuthorizer::class)->canView(auth()->user(), $this->record());
        }

        return app(ChatterAuthorizer::class)->canPost(auth()->user(), $this->record());
    }

    protected function canUseInternalComposer(): bool
    {
        return ! $this->portal
            && app(ChatterAuthorizer::class)->canPostNote(auth()->user(), $this->record());
    }

    /**
     * @return array<string, string>|list<string>
     */
    protected function followerRecipientOptions(bool $keysOnly = false): array
    {
        $options = [];

        foreach ($this->record()->chatter()->followers() as $actor) {
            if (! $actor instanceof Model) {
                continue;
            }

            $key = $actor->getMorphClass().'|'.$actor->getKey();
            $options[$key] = ActorRef::name($actor);
        }

        foreach ($this->record()->chatter()->suggestedRecipients() as $actor) {
            if (! $actor instanceof Model) {
                continue;
            }

            $key = $actor->getMorphClass().'|'.$actor->getKey();
            $options[$key] = ActorRef::name($actor);
        }

        return $keysOnly ? array_keys($options) : $options;
    }

    /**
     * @return array<string, string>
     */
    protected function followerAddOptions(): array
    {
        $existing = Follower::query()
            ->forSubject($this->record())
            ->get()
            ->map(fn (Follower $follower): string => $follower->actor_type.'|'.$follower->actor_id)
            ->all();

        $options = [];

        foreach ($this->record()->chatter()->suggestedRecipients() as $actor) {
            if (! $actor instanceof Model) {
                continue;
            }

            $key = $actor->getMorphClass().'|'.$actor->getKey();

            if (in_array($key, $existing, true)) {
                continue;
            }

            $options[$key] = ActorRef::name($actor);
        }

        return $options;
    }

    /**
     * @return array<string, string>
     */
    protected function activityTypeOptions(): array
    {
        return $this->activityTypes()
            ->mapWithKeys(fn (ActivityType $type): array => [$type->key => $type->name])
            ->all();
    }

    /**
     * @return array<string, string|\BackedEnum>
     */
    protected function activityTypeIcons(): array
    {
        return $this->activityTypes()
            ->mapWithKeys(fn (ActivityType $type): array => [$type->key => $type->resolvedIcon()])
            ->all();
    }

    /**
     * @return Collection<int, ActivityType>
     */
    protected function activityTypes()
    {
        return ActivityType::query()
            ->where('active', true)
            ->whereIn('subject_type', [$this->subjectType, ''])
            ->orderBy('name')
            ->get()
            ->sortBy(fn (ActivityType $type): string => match ($type->key) {
                'todo' => '0',
                'email' => '1',
                'call' => '2',
                'meeting' => '3',
                'upload' => '4',
                default => '5'.$type->name,
            })
            ->values();
    }

    /**
     * @return array<string, string>
     */
    protected function assigneeOptions(): array
    {
        return $this->assigneeChoices()
            ->mapWithKeys(fn (Model $person): array => [
                $person->getMorphClass().'|'.$person->getKey() => ActorRef::name($person),
            ])
            ->all();
    }
}
