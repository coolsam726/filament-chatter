<?php

declare(strict_types=1);

namespace FilamentChatter\Livewire;

use Carbon\Carbon;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\RichEditor\MentionProvider;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Schemas\Schema;
use FilamentChatter\Chatter\ChatterSettings;
use FilamentChatter\Contracts\ChatterAssistant;
use FilamentChatter\Contracts\ChatterTranslator;
use FilamentChatter\Models\Activity;
use FilamentChatter\Models\ActivityType;
use FilamentChatter\Models\Attachment;
use FilamentChatter\Models\CannedResponse;
use FilamentChatter\Models\Follower;
use FilamentChatter\Models\LinkPreview;
use FilamentChatter\Models\Message;
use FilamentChatter\Models\Subtype;
use FilamentChatter\Models\Template;
use FilamentChatter\Models\Concerns\InteractsWithChatter;
use FilamentChatter\Services\ChatterAuthorizer;
use FilamentChatter\Services\ChatterService;
use FilamentChatter\Support\ActorRef;
use FilamentChatter\Support\ChatterChannels;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithFileUploads;

class ChatterPanel extends Component implements HasSchemas
{
    use InteractsWithSchemas;
    use WithFileUploads;

    #[Locked]
    public string $subjectType = '';

    #[Locked]
    public int | string $subjectId = 0;

    #[Locked]
    public bool $portal = false;

    /**
     * @var array<string, mixed>
     */
    public ?array $data = [];

    public string $mode = 'message';

    public bool $expanded = false;

    public string $search = '';

    public bool $showFiles = false;

    public ?int $editingId = null;

    public string $editBody = '';

    /**
     * @var array<int, mixed>
     */
    public array $uploads = [];

    /**
     * @var array<int, array{type: string, id: int|string}>
     */
    public array $to = [];

    /**
     * @var array<int, array{type: string, id: int|string}>
     */
    public array $cc = [];

    public string $mailSubject = '';

    public ?string $scheduledAt = null;

    public ?int $replyTo = null;

    public bool $showActivity = false;

    public string $activityType = 'todo';

    public string $activitySummary = '';

    public string $activityNote = '';

    public ?string $activityDue = null;

    public ?string $activityAssignee = null;

    public bool $followUp = false;

    /**
     * @var array<int, string>
     */
    public array $translations = [];

    public ?string $assistantResult = null;

    public string $assistantPrompt = '';

    public ?int $jumpTo = null;

    public function mount(string $subjectType, int | string $subjectId, bool $portal = false): void
    {
        $this->subjectType = $subjectType;
        $this->subjectId = $subjectId;
        $this->portal = $portal;

        $record = $this->record();
        $user = auth()->user();

        abort_unless(app(ChatterAuthorizer::class)->canView($user, $record), 403);

        $this->showFiles = (bool) app(ChatterService::class)->configuration($record)?->attachmentsOpen;
        $this->mailSubject = \FilamentChatter\Chatter\Chatter::recordLabel($record);
        $this->form->fill(['body' => '']);
        $this->prefillRecipients();
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                RichEditor::make('body')
                    ->hiddenLabel()
                    ->placeholder($this->mode === 'note' ? 'Log an internal note' : 'Send a message')
                    ->mentions(fn (): array => [
                        MentionProvider::make('@')->getSearchResultsUsing(fn (string $search): array => $this->mentionResults($search)),
                        MentionProvider::make('#')->getSearchResultsUsing(fn (string $search): array => $this->channelResults($search)),
                    ]),
            ])
            ->statePath('data');
    }

    public function render(): View
    {
        return view('chatter::livewire.panel', [
            'record' => $this->record(),
            'messages' => $this->threadMessages(),
            'pinned' => $this->threadMessages()->whereNotNull('pinned_at')->get(),
            'activities' => $this->openActivities(),
            'files' => $this->files(),
            'followers' => $this->portal ? collect() : $this->record()->chatter()->followers(),
            'followerRows' => $this->portal ? collect() : Follower::query()->forSubject($this->record())->with('actor', 'subtypes')->get(),
            'subtypes' => $this->subscriptionSubtypes(),
            'suggestions' => $this->record()->chatter()->suggestedRecipients(),
            'templates' => Template::query()->whereIn('subject_type', [$this->subjectType, ''])->orderBy('name')->get(),
            'canned' => CannedResponse::query()->forSubject($this->subjectType)->get(),
            'activityTypes' => ActivityType::query()->where('active', true)->whereIn('subject_type', [$this->subjectType, ''])->orderBy('name')->get(),
            'following' => $this->isFollowing(),
            'blacklistWarnings' => app(ChatterService::class)->blacklistedEmails(ActorRef::manyFind([...$this->to, ...$this->cc])),
            'canNote' => ! $this->portal && app(ChatterAuthorizer::class)->canPostNote(auth()->user(), $this->record()),
            'canPost' => $this->portal
                ? app(ChatterAuthorizer::class)->canView(auth()->user(), $this->record())
                : app(ChatterAuthorizer::class)->canPost(auth()->user(), $this->record()),
            'assistantEnabled' => is_string(ChatterSettings::$assistant) && ChatterSettings::$assistant !== '',
            'translatorEnabled' => is_string(ChatterSettings::$translator) && ChatterSettings::$translator !== '',
            'broadcasting' => ChatterChannels::broadcastingEnabled(),
            'channel' => ChatterChannels::name($this->record()),
            'searchHits' => $this->searchHits(),
        ]);
    }

    public function send(): void
    {
        $record = $this->record();
        $body = (string) ($this->form->getState()['body'] ?? '');
        $parent = $this->replyTo ? Message::query()->find($this->replyTo) : null;
        $scheduled = filled($this->scheduledAt) ? Carbon::parse($this->scheduledAt) : null;
        $recipients = ActorRef::manyFind($this->to);
        $cc = ActorRef::manyFind($this->cc);

        if ($this->portal) {
            abort_unless(app(ChatterAuthorizer::class)->canView(auth()->user(), $record), 403);
        }

        if ($this->mode === 'note' && ! $this->portal) {
            $record->chatter()->note($body, recipients: $recipients, attachments: $this->uploads);
        } else {
            $record->chatter()->post(
                $body,
                recipients: $recipients,
                attachments: $this->uploads,
                subject: $this->mailSubject,
                cc: $cc,
                parent: $parent,
                scheduledAt: $scheduled,
                authorize: ! $this->portal,
            );
        }

        $this->form->fill(['body' => '']);
        $this->uploads = [];
        $this->scheduledAt = null;
        $this->replyTo = null;
        $this->expanded = false;
        $this->dispatch('chatter-updated', reason: 'post');
    }

    public function setMode(string $mode): void
    {
        if ($mode === 'note' && ($this->portal || ! app(ChatterAuthorizer::class)->canPostNote(auth()->user(), $this->record()))) {
            return;
        }

        $this->mode = $mode;

        if ($mode === 'message') {
            $this->prefillRecipients();
        }
    }

    public function toggleFollow(): void
    {
        $user = auth()->user();
        abort_unless($user instanceof Model, 403);
        abort_unless(app(ChatterAuthorizer::class)->canManageFollowers($user, $this->record()) || app(ChatterAuthorizer::class)->canView($user, $this->record()), 403);

        if ($this->isFollowing()) {
            $this->record()->chatter()->unsubscribe($user);
        } else {
            $this->record()->chatter()->subscribe($user);
        }

        $this->dispatch('chatter-updated', reason: 'follower');
    }

    /**
     * @param  array{type: string, id: int|string}  $actor
     */
    public function addFollower(array $actor, bool $notify = false): void
    {
        abort_unless(app(ChatterAuthorizer::class)->canManageFollowers(auth()->user(), $this->record()), 403);
        $model = ActorRef::find($actor);

        if ($model instanceof Model) {
            $this->record()->chatter()->subscribe($model, notify: $notify);
            $this->dispatch('chatter-updated', reason: 'follower');
        }
    }

    /**
     * @param  array{type: string, id: int|string}  $actor
     */
    public function removeFollower(array $actor): void
    {
        abort_unless(app(ChatterAuthorizer::class)->canManageFollowers(auth()->user(), $this->record()), 403);
        $model = ActorRef::find($actor);

        if ($model instanceof Model) {
            $this->record()->chatter()->unsubscribe($model);
            $this->dispatch('chatter-updated', reason: 'follower');
        }
    }

    public function removeFollowerById(int $followerId): void
    {
        $follower = Follower::query()->forSubject($this->record())->findOrFail($followerId);
        $actor = $follower->actor;

        if ($actor instanceof Model) {
            $this->removeFollower(ActorRef::from($actor));
        }
    }

    public function toggleSubtype(int $followerId, string $key): void
    {
        $follower = Follower::query()->forSubject($this->record())->with('subtypes')->findOrFail($followerId);
        $keys = $follower->subtypes->pluck('key');
        $keys = $keys->contains($key) ? $keys->reject(fn (string $existing): bool => $existing === $key) : $keys->push($key);

        $this->updateSubscription($followerId, $keys->values()->all());
    }

    public function addCc(string $value): void
    {
        if (! str_contains($value, '|')) {
            return;
        }

        [$type, $id] = explode('|', $value, 2);
        $this->cc[] = ['type' => $type, 'id' => $id];
    }

    public function highlight(string $html, string $term): string
    {
        $safe = e(trim(strip_tags($html)));

        if (trim($term) === '') {
            return (string) $safe;
        }

        return (string) preg_replace(
            '/('.preg_quote(e($term), '/').')/i',
            '<mark>$1</mark>',
            (string) $safe,
        );
    }

    /**
     * @param  array<int, string>  $keys
     */
    public function updateSubscription(int $followerId, array $keys): void
    {
        abort_unless(app(ChatterAuthorizer::class)->canManageFollowers(auth()->user(), $this->record()), 403);
        $follower = Follower::query()->forSubject($this->record())->findOrFail($followerId);
        $actor = $follower->actor;

        if ($actor instanceof Model) {
            $this->record()->chatter()->subscribe($actor, $keys);
        }
    }

    public function saveEdit(): void
    {
        $message = Message::query()->forSubject($this->record())->findOrFail($this->editingId);
        app(ChatterService::class)->editMessage($message, $this->editBody);
        $this->editingId = null;
        $this->editBody = '';
    }

    public function deleteMessage(int $messageId): void
    {
        $message = Message::query()->forSubject($this->record())->findOrFail($messageId);
        app(ChatterService::class)->deleteMessage($message);
    }

    public function toggleReaction(int $messageId, string $emoji): void
    {
        $user = auth()->user();
        abort_unless($user instanceof Model, 403);
        $message = Message::query()->forSubject($this->record())->findOrFail($messageId);
        app(ChatterService::class)->toggleReaction($message, $user, $emoji);
    }

    public function togglePin(int $messageId): void
    {
        $message = Message::query()->forSubject($this->record())->findOrFail($messageId);
        abort_unless(app(ChatterAuthorizer::class)->canEditMessage(auth()->user(), $message), 403);
        app(ChatterService::class)->togglePin($message);
    }

    public function translate(int $messageId): void
    {
        $translator = ChatterSettings::$translator;

        if (! is_string($translator) || ! is_subclass_of($translator, ChatterTranslator::class)) {
            return;
        }

        $message = Message::query()->forSubject($this->record())->findOrFail($messageId);
        $this->translations[$messageId] = app($translator)->translate((string) $message->body, app()->getLocale());
    }

    public function draftWithAssistant(): void
    {
        $assistant = $this->assistant();

        if ($assistant === null) {
            return;
        }

        $text = $assistant->draft($this->assistantPrompt, $this->record());
        $this->form->fill(['body' => $text]);
        $this->assistantResult = null;
    }

    public function summarize(): void
    {
        $assistant = $this->assistant();

        if ($assistant === null) {
            return;
        }

        $this->assistantResult = $assistant->summarize($this->record(), $this->threadMessages()->limit(30)->get());
    }

    public function scheduleActivity(string $action = 'schedule'): void
    {
        $record = $this->record();
        $assignee = null;

        if ($this->activityAssignee) {
            $assignee = ActorRef::find(json_decode($this->activityAssignee, true) ?: []);
        }

        $activity = app(ChatterService::class)->scheduleActivity(
            $record,
            $this->activityType,
            due: $this->activityDue,
            assignee: $assignee,
            summary: $this->activitySummary,
            note: $this->activityNote,
            complete: in_array($action, ['schedule_done', 'done_next'], true),
            attachments: $this->uploads,
        );

        $this->uploads = [];

        if ($action === 'done_next') {
            $next = $activity->type?->nextType;

            if ($next instanceof ActivityType) {
                $this->activityType = $next->key;
                $this->activitySummary = '';
                $this->followUp = true;
                $this->showActivity = true;

                return;
            }
        }

        if ($action !== 'cancel') {
            $this->showActivity = false;
        }

        $this->dispatch('chatter-updated', reason: 'post');
    }

    public function complete(int $activityId, ?string $feedback = null): void
    {
        $activity = Activity::query()->findOrFail($activityId);
        $this->record()->chatter()->completeActivity($activity, $feedback, $this->uploads);
        $this->uploads = [];
        $next = $activity->type?->nextType;

        if ($next instanceof ActivityType) {
            $this->activityType = $next->key;
            $this->showActivity = true;
            $this->followUp = true;
        }
    }

    public function reschedule(int $activityId, string $due): void
    {
        $activity = Activity::query()->findOrFail($activityId);
        $this->record()->chatter()->rescheduleActivity($activity, $due);
    }

    public function cancelActivity(int $activityId): void
    {
        $activity = Activity::query()->findOrFail($activityId);
        app(ChatterService::class)->cancelActivity($activity);
    }

    public function applyTemplate(int $templateId): void
    {
        $template = Template::query()->findOrFail($templateId);
        $record = $this->record();
        $this->mailSubject = app(ChatterService::class)->renderTemplate((string) $template->mail_subject, $record);
        $this->form->fill([
            'body' => app(ChatterService::class)->renderTemplate((string) $template->body, $record),
        ]);
    }

    public function insertCanned(int $id): void
    {
        $canned = CannedResponse::query()->findOrFail($id);
        $current = (string) ($this->data['body'] ?? '');
        $this->form->fill(['body' => trim($current.' '.$canned->body)]);
    }

    public function hidePreview(int $previewId): void
    {
        LinkPreview::query()->whereKey($previewId)->update(['hidden' => true]);
    }

    public function reply(int $messageId): void
    {
        $message = Message::query()->forSubject($this->record())->findOrFail($messageId);
        $this->replyTo = $message->id;
        $this->mode = 'message';
        $this->expanded = true;
        $this->mailSubject = 'Re: '.($message->mail_subject ?: $message->record_label);
        $quote = '<blockquote>'.e(trim(strip_tags((string) $message->body))).'</blockquote>';
        $this->form->fill(['body' => $quote]);
    }

    public function forward(int $messageId): void
    {
        $message = Message::query()->forSubject($this->record())->findOrFail($messageId);
        $this->replyTo = null;
        $this->mode = 'message';
        $this->expanded = true;
        $this->to = [];
        $this->mailSubject = 'Fwd: '.($message->mail_subject ?: $message->record_label);
        $this->form->fill(['body' => (string) $message->body]);
    }

    public function toggleFiles(): void
    {
        $this->showFiles = ! $this->showFiles;
    }

    public function uploadFiles(): void
    {
        foreach ($this->uploads as $upload) {
            $this->record()->chatter()->attach($upload);
        }

        $this->uploads = [];
        $this->showFiles = true;
        $this->dispatch('chatter-updated', reason: 'attachment');
    }

    /**
     * @return array<string, string>
     */
    protected function mentionResults(string $search): array
    {
        $results = [];

        foreach (ChatterSettings::$mentionables as $alias => $definition) {
            /** @var class-string<Model> $class */
            $class = $definition['model'];

            if (! class_exists($class)) {
                continue;
            }

            $query = $class::query();

            if ($search !== '') {
                $query->where(function ($inner) use ($search, $definition): void {
                    foreach ($definition['columns'] as $column) {
                        $inner->orWhere($column, 'like', '%'.$search.'%');
                    }
                });
            }

            foreach ($query->limit(8)->get() as $model) {
                if (! app(ChatterAuthorizer::class)->canMention(auth()->user(), $model)) {
                    continue;
                }

                $results[$alias.':'.$model->getKey()] = ActorRef::name($model);
            }
        }

        return $results;
    }

    /**
     * @return array<string, string>
     */
    protected function channelResults(string $search): array
    {
        if (! ChatterSettings::$channelMentions instanceof \Closure) {
            return [];
        }

        $resolved = (ChatterSettings::$channelMentions)([$search], $this->record());

        if (! is_array($resolved)) {
            return [];
        }

        $results = [];

        foreach ($resolved as $key => $label) {
            if (is_string($label)) {
                $results['channel:'.$key] = $label;
            }
        }

        return $results;
    }

    protected function record(): Model
    {
        abort_unless(class_exists($this->subjectType) && is_subclass_of($this->subjectType, Model::class), 404);
        abort_unless(in_array(InteractsWithChatter::class, class_uses_recursive($this->subjectType), true), 404);

        return $this->subjectType::query()->findOrFail($this->subjectId);
    }

    protected function threadMessages()
    {
        return $this->record()->chatter()->messages(auth()->user(), $this->portal);
    }

    /**
     * @return Collection<int, Message>
     */
    protected function searchHits(): Collection
    {
        if (trim($this->search) === '') {
            return collect();
        }

        return $this->threadMessages()
            ->where('body', 'like', '%'.str_replace(['%', '_'], ['\\%', '\\_'], $this->search).'%')
            ->limit(20)
            ->get();
    }

    /**
     * @return Collection<int, Activity>
     */
    protected function openActivities(): Collection
    {
        if ($this->portal) {
            return collect();
        }

        return Activity::query()
            ->open()
            ->where('subject_type', $this->subjectType)
            ->where('subject_id', $this->subjectId)
            ->with('type')
            ->orderBy('due_at')
            ->get();
    }

    /**
     * @return Collection<int, Attachment>
     */
    protected function files(): Collection
    {
        return Attachment::query()
            ->where('subject_type', $this->subjectType)
            ->where('subject_id', $this->subjectId)
            ->latest()
            ->get();
    }

    /**
     * @return Collection<int, Subtype>
     */
    protected function subscriptionSubtypes(): Collection
    {
        return Subtype::query()
            ->where('hidden', false)
            ->whereIn('subject_type', [$this->subjectType, ''])
            ->orderBy('sequence')
            ->get();
    }

    protected function isFollowing(): bool
    {
        $user = auth()->user();

        if (! $user instanceof Model) {
            return false;
        }

        return Follower::query()
            ->forSubject($this->record())
            ->where('actor_type', $user->getMorphClass())
            ->where('actor_id', $user->getKey())
            ->exists();
    }

    protected function prefillRecipients(): void
    {
        $this->to = ActorRef::many($this->record()->chatter()->followers()->all());
    }

    protected function assistant(): ?ChatterAssistant
    {
        $class = ChatterSettings::$assistant;

        if (! is_string($class) || ! is_subclass_of($class, ChatterAssistant::class)) {
            return null;
        }

        return app($class);
    }
}
