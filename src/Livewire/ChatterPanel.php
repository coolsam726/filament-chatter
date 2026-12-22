<?php

declare(strict_types=1);

namespace Coolsam\Chatter\Livewire;

use Carbon\Carbon;
use Coolsam\Chatter\Chatter\Chatter;
use Coolsam\Chatter\Chatter\ChatterSettings;
use Coolsam\Chatter\Contracts\ChatterAssistant;
use Coolsam\Chatter\Contracts\ChatterTranslator;
use Coolsam\Chatter\Livewire\Concerns\HasChatterActions;
use Coolsam\Chatter\Models\Activity;
use Coolsam\Chatter\Models\ActivityType;
use Coolsam\Chatter\Models\Attachment;
use Coolsam\Chatter\Models\CannedResponse;
use Coolsam\Chatter\Models\Concerns\InteractsWithChatter;
use Coolsam\Chatter\Models\Follower;
use Coolsam\Chatter\Models\LinkPreview;
use Coolsam\Chatter\Models\Message;
use Coolsam\Chatter\Models\Subtype;
use Coolsam\Chatter\Models\Template;
use Coolsam\Chatter\Services\ChatterAuthorizer;
use Coolsam\Chatter\Services\ChatterService;
use Coolsam\Chatter\Support\ActorRef;
use Coolsam\Chatter\Support\ChatterChannels;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Notifications\Notification;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Schemas\Schema;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * @property-read mixed $form
 */
class ChatterPanel extends Component implements HasActions, HasSchemas
{
    use HasChatterActions;
    use InteractsWithActions;
    use InteractsWithSchemas;

    #[Locked]
    public string $subjectType = '';

    #[Locked]
    public int|string $subjectId = 0;

    #[Locked]
    public bool $portal = false;

    /**
     * @var array<string, mixed>
     */
    public ?array $data = [];

    public string $mode = 'message';

    public bool $composerOpen = true;

    public bool $activityDialog = false;

    public string $tab = 'message';

    public bool $expanded = false;

    public string $search = '';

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

    public ?int $previewId = null;

    /**
     * Oldest id of the contiguous latest-first pages already requested.
     * Null means only the latest page is loaded.
     */
    #[Locked]
    public ?int $oldestLoadedId = null;

    private const PAGE_SIZE = 20;

    private const JUMP_WINDOW = 10;

    public function mount(string $subjectType, int|string $subjectId, bool $portal = false): void
    {
        $this->subjectType = $subjectType;
        $this->subjectId = $subjectId;
        $this->portal = $portal;

        $record = $this->record();
        $user = auth()->user();

        abort_unless(app(ChatterAuthorizer::class)->canView($user, $record), 403);

        $this->mailSubject = Chatter::recordLabel($record);
        $this->form->fill(['body' => '']);
        $this->prefillRecipients();
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([])
            ->statePath('data');
    }

    public function render(): View
    {
        [$messages, $hasOlder, $contiguousFloor] = $this->visibleTimeline();
        [$previewFile, $previewHasPrevious, $previewHasNext] = $this->previewState();

        return view('chatter::livewire.panel', [
            'record' => $this->record(),
            'messages' => $messages,
            'hasOlder' => $hasOlder,
            'contiguousFloor' => $contiguousFloor,
            'pinned' => $this->threadMessages()->whereNotNull('pinned_at')->get(),
            'activities' => $this->openActivities(),
            'canNote' => $this->canUseInternalComposer(),
            'canPost' => $this->canUseComposer(),
            'translatorEnabled' => is_string(ChatterSettings::$translator) && ChatterSettings::$translator !== '',
            'broadcasting' => ChatterChannels::broadcastingEnabled(),
            'channel' => ChatterChannels::name($this->record()),
            'previewFile' => $previewFile,
            'previewHasPrevious' => $previewHasPrevious,
            'previewHasNext' => $previewHasNext,
        ]);
    }

    public function send(): void
    {
        $record = $this->record();
        $body = (string) (is_array($this->data) ? ($this->data['body'] ?? '') : '');
        $parent = $this->replyTo ? Message::query()->find($this->replyTo) : null;
        $scheduled = filled($this->scheduledAt) ? Carbon::parse($this->scheduledAt) : null;

        if ($this->portal) {
            abort_unless(app(ChatterAuthorizer::class)->canView(auth()->user(), $record), 403);
        }

        // External is a public comment on the discussions subtype, so follower
        // mail uses the existing fan-out. Internal is a comment on the internal
        // note subtype: staff can read it, and customers are not mailed.
        // Note stays kind note.
        if ($this->mode === 'note' && ! $this->portal) {
            $record->chatter()->note($body, attachments: $this->uploads);
        } elseif ($this->mode === 'internal' && ! $this->portal) {
            $record->chatter()->post(
                $body,
                recipients: $this->internalStaffRecipients(),
                attachments: $this->uploads,
                kind: 'comment',
                subtype: 'note',
            );
        } else {
            $record->chatter()->post(
                $body,
                recipients: ActorRef::manyFind($this->to),
                attachments: $this->uploads,
                subject: $this->mailSubject,
                cc: ActorRef::manyFind($this->cc),
                parent: $parent,
                scheduledAt: $scheduled,
                kind: 'comment',
                authorize: ! $this->portal,
            );
        }

        if (! is_array($this->data)) {
            $this->data = [];
        }

        $this->data['body'] = '';
        $this->form->fill(['body' => '']);
        $this->uploads = [];
        $this->scheduledAt = null;
        $this->replyTo = null;
        $this->expanded = false;
        $this->dispatch('chatter-updated', reason: 'post');
    }

    public function setMode(string $mode): void
    {
        if ($mode === 'external') {
            $mode = 'message';
        }

        if (! in_array($mode, ['message', 'internal', 'note'], true)) {
            return;
        }

        if (in_array($mode, ['note', 'internal'], true) && ($this->portal || ! app(ChatterAuthorizer::class)->canPostNote(auth()->user(), $this->record()))) {
            return;
        }

        $this->mode = $mode;
        $this->tab = 'message';
        $this->composerOpen = true;
        $this->activityDialog = false;

        if ($mode === 'message') {
            $this->prefillRecipients();
        }
    }

    public function openMode(string $mode): void
    {
        if ($mode === 'external') {
            $mode = 'message';
        }

        // External and Internal are composer modes. Clicking the open mode
        // keeps the form up; it does not collapse it.
        if ($this->composerOpen && $this->tab === 'message' && $this->mode === $mode && ! $this->activityDialog) {
            return;
        }

        $this->setMode($mode);
    }

    public function selectTab(string $tab): void
    {
        if (! in_array($tab, $this->availableTabs(), true)) {
            return;
        }

        $this->tab = $tab;
        $this->activityDialog = $tab === 'activities';

        if ($tab === 'activities') {
            $this->prepareActivity();
            $this->composerOpen = false;
        }
    }

    public function toggleTool(string $tab): void
    {
        if (! in_array($tab, ['search', 'following', 'files'], true)) {
            return;
        }

        if ($this->tab === $tab) {
            $this->tab = 'message';

            return;
        }

        $this->selectTab($tab);
    }

    public function discardActivity(): void
    {
        $this->activityDialog = false;
        $this->activitySummary = '';
        $this->activityNote = '';
        $this->activityDue = null;

        if ($this->tab === 'activities') {
            $this->tab = 'message';
        }

        $this->composerOpen = true;
    }

    public function selectActivityType(string $key): void
    {
        $type = ActivityType::query()
            ->where('key', $key)
            ->where('active', true)
            ->whereIn('subject_type', [$this->subjectType, ''])
            ->first();

        if (! $type instanceof ActivityType) {
            return;
        }

        $previous = ActivityType::findFor($this->activityType, $this->subjectType);
        $this->activityType = $type->key;

        if (trim($this->activitySummary) === '' || $this->activitySummary === $previous?->name) {
            $this->activitySummary = (string) $type->name;
        }
    }

    public function removeTo(int $index): void
    {
        $rows = array_values($this->to);
        unset($rows[$index]);
        $this->to = array_values($rows);
    }

    public function addTo(string $value): void
    {
        if (! str_contains($value, '|')) {
            return;
        }

        [$type, $id] = explode('|', $value, 2);

        foreach ($this->to as $row) {
            if (($row['type'] ?? null) === $type && (string) ($row['id'] ?? '') === (string) $id) {
                return;
            }
        }

        $this->to[] = ['type' => $type, 'id' => $id];
    }

    /**
     * @param  array{type?: string, id?: int|string}  $recipient
     */
    public function recipientName(array $recipient): string
    {
        $model = ActorRef::find($recipient);

        return $model instanceof Model ? ActorRef::name($model) : 'Recipient';
    }

    public function viewerName(): string
    {
        $user = auth()->user();

        return $user instanceof Model ? ActorRef::name($user) : '';
    }

    public function messageIsExternal(Message $message): bool
    {
        if ($message->kind === 'email') {
            return true;
        }

        if ($message->kind !== 'comment') {
            return false;
        }

        if ((bool) ($message->subtype?->internal)) {
            return false;
        }

        return filled($message->to_recipients);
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
        app(ChatterService::class)->toggleReaction($message, $user, $emoji === 'like' ? '👍' : $emoji);
    }

    public function togglePin(int $messageId): void
    {
        $record = $this->record();
        abort_unless(app(ChatterAuthorizer::class)->canView(auth()->user(), $record), 403);
        $message = Message::query()->forSubject($record)->findOrFail($messageId);
        app(ChatterService::class)->togglePin($message);
    }

    public function copyMessageLink(int $messageId): void
    {
        $message = Message::query()->forSubject($this->record())->findOrFail($messageId);
        $id = (int) $message->id;

        $this->js(<<<JS
            const url = new URL(window.location.href);
            url.hash = 'message-{$id}';
            const link = url.toString();
            if (navigator.clipboard && navigator.clipboard.writeText) {
                navigator.clipboard.writeText(link);
            }
        JS);

        Notification::make()
            ->title(__('filament-chatter::chatter.notifications.link_copied'))
            ->success()
            ->send();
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
                $this->tab = 'activities';
                $this->activityDialog = true;
                $this->composerOpen = false;
                $this->prepareActivity();

                return;
            }
        }

        $this->activityDialog = false;
        $this->activitySummary = '';
        $this->activityNote = '';
        $this->activityDue = null;
        $this->followUp = false;

        if ($this->tab === 'activities') {
            $this->tab = 'message';
        }

        $this->composerOpen = true;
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
            $this->activitySummary = '';
            $this->tab = 'activities';
            $this->activityDialog = true;
            $this->composerOpen = false;
            $this->followUp = true;
            $this->prepareActivity();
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

    public function openPreview(int $attachmentId): void
    {
        $attachment = $this->findSubjectAttachment($attachmentId);

        if (! $attachment instanceof Attachment || ! $attachment->isPreviewable()) {
            return;
        }

        $this->previewId = (int) $attachment->id;
    }

    public function closePreview(): void
    {
        $this->previewId = null;
    }

    public function showPreviousPreview(): void
    {
        $index = $this->previewableIndex();

        if ($index === null || $index <= 0) {
            return;
        }

        $previous = $this->previewableFiles()->get($index - 1);

        if ($previous instanceof Attachment) {
            $this->previewId = (int) $previous->id;
        }
    }

    public function showNextPreview(): void
    {
        $files = $this->previewableFiles();
        $index = $this->previewableIndex();

        if ($index === null || $index >= $files->count() - 1) {
            return;
        }

        $next = $files->get($index + 1);

        if ($next instanceof Attachment) {
            $this->previewId = (int) $next->id;
        }
    }

    public function reply(int $messageId): void
    {
        Message::query()->forSubject($this->record())->findOrFail($messageId);
        $this->mountAction('external', ['replyTo' => $messageId]);
    }

    public function forward(int $messageId): void
    {
        Message::query()->forSubject($this->record())->findOrFail($messageId);
        $this->mountAction('external', ['forwardId' => $messageId]);
    }

    public function openEditMessage(int $messageId): void
    {
        $message = Message::query()->forSubject($this->record())->findOrFail($messageId);
        abort_unless(app(ChatterAuthorizer::class)->canEditMessage(auth()->user(), $message), 403);
        $this->mountAction('editMessage', ['messageId' => $messageId]);
    }

    public function loadOlder(): void
    {
        $query = $this->threadMessages();
        $boundary = $this->oldestLoadedId ?? (clone $query)->limit(self::PAGE_SIZE)->pluck('id')->min();

        if ($boundary === null) {
            return;
        }

        $olderIds = (clone $query)
            ->where('id', '<', $boundary)
            ->limit(self::PAGE_SIZE)
            ->pluck('id');

        if ($olderIds->isEmpty()) {
            return;
        }

        $this->oldestLoadedId = (int) $olderIds->min();
    }

    public function focusMessage(int $messageId): void
    {
        $message = $this->threadMessages()->whereKey($messageId)->first();

        if (! $message instanceof Message) {
            return;
        }

        $this->jumpTo = (int) $message->id;
        $id = $this->jumpTo;

        $this->js(<<<JS
            const item = document.getElementById('message-{$id}');
            if (! item) return;
            const scroller = item.closest('.fc-scroll');
            if (! scroller) {
                item.scrollIntoView({ block: 'center', behavior: 'smooth' });
                return;
            }
            const inner = scroller.scrollHeight > scroller.clientHeight + 1;
            scroller.dataset.suspendLoad = '1';
            if (inner) {
                const itemRect = item.getBoundingClientRect();
                const scrollerRect = scroller.getBoundingClientRect();
                const next = scroller.scrollTop + (itemRect.top - scrollerRect.top) - (scroller.clientHeight / 2) + (itemRect.height / 2);
                scroller.scrollTo({ top: Math.max(0, next), behavior: 'smooth' });
            } else {
                item.scrollIntoView({ block: 'center', behavior: 'smooth' });
            }
            window.setTimeout(() => { scroller.dataset.suspendLoad = '0'; }, 800);
        JS);
    }

    protected function record(): Model
    {
        abort_unless(class_exists($this->subjectType) && is_subclass_of($this->subjectType, Model::class), 404);

        $usesTrait = in_array(InteractsWithChatter::class, class_uses_recursive($this->subjectType), true);
        abort_unless($usesTrait || method_exists($this->subjectType, 'chatter'), 404);

        return $this->subjectType::query()->findOrFail($this->subjectId);
    }

    protected function threadMessages()
    {
        return $this->record()->chatter()->messages(auth()->user(), $this->portal);
    }

    /**
     * Latest page, plus older pages the reader has asked for, plus a window
     * around a search jump that sits outside that range.
     *
     * @return array{0: Collection<int, Message>, 1: bool, 2: int|null}
     */
    protected function visibleTimeline(): array
    {
        $query = $this->threadMessages();

        if ($this->oldestLoadedId === null) {
            $contiguous = (clone $query)->limit(self::PAGE_SIZE)->get();
            $floor = $contiguous->min('id');
        } else {
            $floor = $this->oldestLoadedId;
            $contiguous = (clone $query)->where('id', '>=', $floor)->get();
        }

        $floor = $floor !== null ? (int) $floor : null;
        $window = collect();

        if ($this->jumpTo !== null && ($floor === null || (int) $this->jumpTo < $floor)) {
            $targetId = (int) $this->jumpTo;
            $exists = (clone $query)->whereKey($targetId)->exists();

            if ($exists) {
                $newer = (clone $query)
                    ->where('id', '>', $targetId)
                    ->reorder('id')
                    ->limit(self::JUMP_WINDOW)
                    ->get();
                $older = (clone $query)
                    ->where('id', '<=', $targetId)
                    ->limit(self::JUMP_WINDOW)
                    ->get();
                $window = $older
                    ->concat($newer)
                    ->unique('id')
                    ->filter(fn (Message $message): bool => $floor === null || (int) $message->id < $floor)
                    ->values();
            }
        }

        $messages = $contiguous
            ->concat($window)
            ->unique('id')
            ->sortByDesc(fn (Message $message): int => (int) $message->id)
            ->values();

        $hasOlder = $floor !== null && (clone $query)->where('id', '<', $floor)->exists();

        return [$messages, $hasOlder, $floor];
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
     * @return Collection<int, Attachment>
     */
    protected function previewableFiles(): Collection
    {
        return $this->files()
            ->filter(fn (Attachment $attachment): bool => $attachment->isPreviewable())
            ->values();
    }

    protected function findSubjectAttachment(int $attachmentId): ?Attachment
    {
        $attachment = Attachment::query()
            ->where('subject_type', $this->subjectType)
            ->where('subject_id', $this->subjectId)
            ->whereKey($attachmentId)
            ->first();

        return $attachment instanceof Attachment ? $attachment : null;
    }

    protected function previewableIndex(): ?int
    {
        if ($this->previewId === null) {
            return null;
        }

        $index = $this->previewableFiles()->search(
            fn (Attachment $attachment): bool => $attachment->id === $this->previewId,
        );

        return is_int($index) ? $index : null;
    }

    /**
     * @return array{0: ?Attachment, 1: bool, 2: bool}
     */
    protected function previewState(): array
    {
        if ($this->previewId === null) {
            return [null, false, false];
        }

        $previewFile = $this->findSubjectAttachment($this->previewId);

        if (! $previewFile instanceof Attachment || ! $previewFile->isPreviewable()) {
            return [null, false, false];
        }

        $index = $this->previewableIndex();
        $count = $this->previewableFiles()->count();

        return [
            $previewFile,
            is_int($index) && $index > 0,
            is_int($index) && $index < $count - 1,
        ];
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

    protected function prepareActivity(): void
    {
        if ($this->activityType === '') {
            $this->activityType = 'todo';
        }

        $user = auth()->user();

        if ($user instanceof Model && ($this->activityAssignee === null || $this->activityAssignee === '')) {
            $this->activityAssignee = json_encode(ActorRef::from($user));
        }

        if (trim($this->activitySummary) === '') {
            $type = ActivityType::findFor($this->activityType, $this->subjectType);
            $this->activitySummary = (string) ($type->name ?? '');
        }
    }

    /**
     * @return Collection<int, Model>
     */
    protected function assigneeChoices(): Collection
    {
        $model = config('auth.providers.users.model');
        $choices = collect();

        if (is_string($model) && class_exists($model) && is_subclass_of($model, Model::class)) {
            $choices = $model::query()->orderBy('name')->limit(50)->get();
        }

        $user = auth()->user();

        if ($user instanceof Model && ! $choices->contains(fn (Model $row): bool => $row->is($user))) {
            $choices->prepend($user);
        }

        return $choices->values();
    }

    /**
     * Staff followers get the existing in-app channel. Contacts are left out
     * so an internal message does not email customers. The internal subtype
     * also skips the follower mail fan-out.
     *
     * @return array<int, Model>
     */
    protected function internalStaffRecipients(): array
    {
        $authorizer = app(ChatterAuthorizer::class);

        return $this->record()->chatter()->followers()
            ->filter(fn ($actor): bool => $actor instanceof Authenticatable && $authorizer->isInternal($actor))
            ->values()
            ->all();
    }

    /**
     * @return list<string>
     */
    protected function availableTabs(): array
    {
        if ($this->portal) {
            return ['message', 'search', 'files'];
        }

        return ['message', 'activities', 'following', 'search', 'files'];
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
