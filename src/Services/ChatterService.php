<?php

declare(strict_types=1);

namespace Coolsam\Chatter\Services;

use Carbon\CarbonInterface;
use Coolsam\Chatter\Chatter\Chatter;
use Coolsam\Chatter\Chatter\ChatterContext;
use Coolsam\Chatter\Chatter\ChatterRegistry;
use Coolsam\Chatter\Chatter\ChatterSettings;
use Coolsam\Chatter\Contracts\ChatterChannel;
use Coolsam\Chatter\Events\ChatterUpdated;
use Coolsam\Chatter\Models\Activity;
use Coolsam\Chatter\Models\ActivityPlan;
use Coolsam\Chatter\Models\ActivityPlanLine;
use Coolsam\Chatter\Models\ActivityType;
use Coolsam\Chatter\Models\Attachment;
use Coolsam\Chatter\Models\Blacklist;
use Coolsam\Chatter\Models\Follower;
use Coolsam\Chatter\Models\Message;
use Coolsam\Chatter\Models\ScheduledMessage;
use Coolsam\Chatter\Models\Subtype;
use Coolsam\Chatter\Models\Template;
use Coolsam\Chatter\Models\TrackingValue;
use Coolsam\Chatter\Support\ActorRef;
use Coolsam\Chatter\Support\ChatterChannels;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

class ChatterService
{
    public function __construct(
        protected HtmlSanitizer $sanitizer,
        protected MentionParser $mentions,
        protected ValueFormatter $values,
        protected ChatterAuthorizer $authorizer,
        protected NotificationDispatcher $notifications,
        protected LinkPreviewFetcher $previews,
    ) {}

    public function configuration(Model $record): ?Chatter
    {
        if (! ChatterRegistry::has($record)) {
            ChatterRegistry::discoverInstalledPanels();
        }

        return ChatterRegistry::get($record);
    }

    /**
     * @param  array<int, Model>  $recipients
     * @param  array<int, Model>  $cc
     * @param  array<int, Model>  $mentions
     * @param  array<int, mixed>  $attachments
     */
    public function post(
        Model $record,
        string $body,
        array $recipients = [],
        array $cc = [],
        array $mentions = [],
        array $attachments = [],
        ?string $subject = null,
        ?Message $parent = null,
        string $kind = 'comment',
        ?string $subtype = null,
        ?Model $author = null,
        ?CarbonInterface $scheduledAt = null,
        ?string $emailFrom = null,
        bool $authorize = true,
        bool $notify = true,
    ): Message|ScheduledMessage {
        $configuration = $this->configuration($record);

        if ($authorize) {
            $this->guardPost($record, $kind);
        }

        if ($scheduledAt !== null) {
            return $this->schedule($record, $body, $recipients, $cc, $attachments, $subject, $parent, $kind, $scheduledAt, $author);
        }

        $clean = $this->sanitizer->clean($body);
        $parsedMentions = $this->mentions->modelsFromHtml($clean);
        $mentionModels = $this->uniqueModels([...$mentions, ...$parsedMentions]);
        $channelTokens = $this->mentions->channelTokens($clean);

        if ($channelTokens !== [] && ChatterSettings::$channelMentions instanceof \Closure) {
            $resolved = (ChatterSettings::$channelMentions)($channelTokens, $record);

            if (is_array($resolved)) {
                foreach ($resolved as $model) {
                    if ($model instanceof Model) {
                        $mentionModels[] = $model;
                    }
                }

                $mentionModels = $this->uniqueModels($mentionModels);
            }
        }

        $author ??= Auth::user() instanceof Model ? Auth::user() : null;
        $subtypeModel = $this->subtypeFor($record, $subtype ?? $this->defaultSubtypeKey($kind));
        $domain = ChatterSettings::$mailDomain ?: config('chatter.mail_domain') ?: 'localhost';

        $message = new Message;
        $message->forceFill([
            'uuid' => (string) Str::uuid(),
            'subject_type' => $record->getMorphClass(),
            'subject_id' => $record->getKey(),
            'author_type' => $author?->getMorphClass(),
            'author_id' => $author?->getKey(),
            'subtype_id' => $subtypeModel?->id,
            'parent_id' => $parent?->id,
            'kind' => $kind,
            'mail_subject' => $subject ?: Chatter::recordLabel($record),
            'body' => $clean,
            'record_label' => Chatter::recordLabel($record),
            'email_from' => $emailFrom,
            'to_recipients' => ActorRef::many($recipients),
            'cc_recipients' => ActorRef::many($cc),
            'mentioned' => ActorRef::many($mentionModels),
        ]);
        $message->email_message_id = '<'.$message->uuid.'@'.$domain.'>';
        $message->save();

        foreach ($attachments as $file) {
            $this->attach($record, $file, $message, $author);
        }

        if ($notify && $kind !== 'system') {
            $this->notifications->fanout($message, $recipients, $mentionModels, $cc);
        } elseif ($notify && $kind === 'system' && $subtypeModel !== null && ! $subtypeModel->internal) {
            $this->notifications->fanout($message, $recipients, $mentionModels, $cc);
        }

        $this->dispatchChannel($message, [...$recipients, ...$mentionModels]);
        $this->previews->queueFor($message);
        $this->broadcast($record);

        return $message;
    }

    public function note(Model $record, string $body, array $recipients = [], array $mentions = [], array $attachments = []): Message
    {
        $message = $this->post(
            $record,
            $body,
            recipients: $recipients,
            mentions: $mentions,
            attachments: $attachments,
            kind: 'note',
            subtype: 'note',
        );

        return $message instanceof Message ? $message : throw new \RuntimeException('A note cannot be scheduled from note().');
    }

    /**
     * @param  array<int, Model>  $recipients
     * @param  array<int, Model>  $cc
     * @param  array<int, mixed>  $attachments
     */
    public function schedule(
        Model $record,
        string $body,
        array $recipients,
        array $cc,
        array $attachments,
        ?string $subject,
        ?Message $parent,
        string $kind,
        CarbonInterface $scheduledAt,
        ?Model $author = null,
    ): ScheduledMessage {
        $author ??= Auth::user() instanceof Model ? Auth::user() : null;
        $stored = [];

        foreach ($attachments as $file) {
            $attachment = $this->attach($record, $file, null, $author);
            $stored[] = $attachment->id;
        }

        return ScheduledMessage::query()->create([
            'subject_type' => $record->getMorphClass(),
            'subject_id' => $record->getKey(),
            'author_type' => $author?->getMorphClass(),
            'author_id' => $author?->getKey(),
            'parent_id' => $parent?->id,
            'kind' => $kind,
            'mail_subject' => $subject ?: Chatter::recordLabel($record),
            'body' => $this->sanitizer->clean($body),
            'scheduled_at' => $scheduledAt,
            'to_recipients' => ActorRef::many($recipients),
            'cc_recipients' => ActorRef::many($cc),
            'attachment_paths' => $stored,
        ]);
    }

    public function publishDueScheduled(): int
    {
        $due = ScheduledMessage::query()
            ->whereNull('posted_message_id')
            ->where('scheduled_at', '<=', now())
            ->get();

        $count = 0;

        foreach ($due as $scheduled) {
            $record = $scheduled->subject;

            if (! $record instanceof Model) {
                continue;
            }

            $attachments = Attachment::query()->whereIn('id', $scheduled->attachment_paths ?? [])->get()->all();
            $posted = $this->post(
                $record,
                (string) $scheduled->body,
                recipients: ActorRef::manyFind($scheduled->to_recipients ?? []),
                cc: ActorRef::manyFind($scheduled->cc_recipients ?? []),
                attachments: $attachments,
                subject: $scheduled->mail_subject,
                parent: $scheduled->parent,
                kind: $scheduled->kind,
                author: $scheduled->author instanceof Model ? $scheduled->author : null,
                authorize: false,
            );

            if ($posted instanceof Message) {
                $scheduled->update(['posted_message_id' => $posted->id]);
                $count++;
            }
        }

        return $count;
    }

    public function handleCreated(Model $record): void
    {
        if (ChatterContext::isPaused()) {
            return;
        }

        $configuration = $this->configuration($record);

        if ($configuration === null) {
            return;
        }

        $this->ensureSubtypes($configuration);

        if (ChatterContext::allowsLogging() && ChatterContext::allowsTracking() && $configuration->logCreated) {
            $this->post(
                $record,
                'Record created',
                kind: 'system',
                subtype: 'note',
                authorize: false,
                notify: false,
            );
        }

        if (! ChatterContext::allowsSubscription()) {
            return;
        }

        $user = Auth::user();

        if ($configuration->subscribeOnCreate && $user instanceof Model) {
            $this->subscribe($record, $user);
        }

        $this->subscribeUserFields($record, $configuration);
        $this->inheritFromParents($record, $configuration);
    }

    public function handleUpdated(Model $record): void
    {
        if (! ChatterContext::allowsTracking() || ChatterContext::isPaused()) {
            if (ChatterContext::allowsSubscription()) {
                $configuration = $this->configuration($record);

                if ($configuration !== null) {
                    $this->subscribeUserFields($record, $configuration, onlyChanged: true);
                }
            }

            return;
        }

        $configuration = $this->configuration($record);

        if ($configuration === null || $configuration->tracked === []) {
            return;
        }

        $this->ensureSubtypes($configuration);

        $changes = [];

        foreach ($configuration->tracked as $index => $field) {
            if (! $record->wasChanged($field) || $this->values->isSensitive($field) || in_array($field, $record->getHidden(), true)) {
                continue;
            }

            $changes[] = $this->values->format(
                $record,
                $configuration,
                $field,
                $record->getOriginal($field),
                $record->getAttribute($field),
                $index,
            );
        }

        if ($changes !== []) {
            $subtype = $this->trackingSubtype($record, $configuration);
            $message = $this->post(
                $record,
                $subtype->description ?: 'Updated '.implode(', ', array_column($changes, 'label')),
                kind: 'system',
                subtype: $subtype->key,
                authorize: false,
                notify: true,
            );

            if ($message instanceof Message) {
                foreach ($changes as $change) {
                    TrackingValue::query()->create([
                        'message_id' => $message->id,
                        ...$change,
                    ]);
                }

                foreach ($changes as $change) {
                    $templateKey = $configuration->templatesOn[$change['field']] ?? null;

                    if ($templateKey === null) {
                        continue;
                    }

                    $this->sendTemplate($record, $templateKey, authorize: false);
                }
            }
        }

        if (ChatterContext::allowsSubscription()) {
            $this->subscribeUserFields($record, $configuration, onlyChanged: true);
        }
    }

    /**
     * Post a related-model create / update / delete onto the parent timeline.
     *
     * @param  array{fields: array<int, string>, title: ?string, label: ?string}  $options
     * @param  'added'|'updated'|'deleted'  $action
     * @param  list<array{field: string, label: string, value_type: string, old_display: ?string, new_display: ?string, old_value: mixed, new_value: mixed, currency: ?string, sort: int}>  $changes
     */
    public function logRelatedChange(
        Model $parent,
        string $relation,
        array $options,
        string $action,
        Model $child,
        array $changes,
    ): ?Message {
        if (! ChatterContext::allowsTracking() || ChatterContext::isPaused()) {
            return null;
        }

        if ($this->configuration($parent) === null) {
            return null;
        }

        $label = $options['label'] ?? Str::headline(Str::singular($relation));

        $titleAttribute = $options['title'] ?? null;
        $title = null;

        if (is_string($titleAttribute) && $titleAttribute !== '') {
            $raw = $child->getAttribute($titleAttribute);

            if (filled($raw) && is_scalar($raw)) {
                $title = (string) $raw;
            }
        }

        $verb = match ($action) {
            'added' => 'added',
            'deleted' => 'deleted',
            default => 'updated',
        };

        $body = $title !== null
            ? sprintf('%s %s: %s', $label, $verb, $title)
            : sprintf('%s %s', $label, $verb);
        $message = $this->post(
            $parent,
            $body,
            kind: 'system',
            subtype: 'note',
            authorize: false,
            notify: true,
        );

        if (! $message instanceof Message) {
            return null;
        }

        foreach ($changes as $change) {
            TrackingValue::query()->create([
                'message_id' => $message->id,
                ...$change,
            ]);
        }

        return $message;
    }

    /**
     * @param  array<int, string>  $subtypeKeys
     */
    public function subscribe(Model $record, Model $actor, array $subtypeKeys = [], bool $cascade = true): Follower
    {
        $configuration = $this->configuration($record);
        $this->ensureSubtypes($configuration);

        $follower = Follower::query()->firstOrCreate([
            'subject_type' => $record->getMorphClass(),
            'subject_id' => $record->getKey(),
            'actor_type' => $actor->getMorphClass(),
            'actor_id' => $actor->getKey(),
        ]);

        $keys = $subtypeKeys !== [] ? $subtypeKeys : $this->defaultSubscriptionKeys($record);

        $ids = Subtype::query()
            ->whereIn('key', $keys)
            ->whereIn('subject_type', [$record->getMorphClass(), ''])
            ->pluck('id');

        $follower->subtypes()->sync($ids);

        if ($cascade) {
            $this->cascadeFollowerToChildren($record, $actor, $keys);
        }

        return $follower;
    }

    public function unsubscribe(Model $record, Model $actor): void
    {
        Follower::query()
            ->forSubject($record)
            ->where('actor_type', $actor->getMorphClass())
            ->where('actor_id', $actor->getKey())
            ->delete();
    }

    /**
     * @return Collection<int, Model>
     */
    public function followers(Model $record): Collection
    {
        return Follower::query()
            ->forSubject($record)
            ->with('actor')
            ->get()
            ->map(fn (Follower $follower) => $follower->actor)
            ->filter(fn ($actor) => $actor instanceof Model)
            ->values();
    }

    /**
     * @return Collection<int, Model>
     */
    public function suggestedRecipients(Model $record): Collection
    {
        $configuration = $this->configuration($record);
        $items = collect();

        foreach ($configuration !== null ? $configuration->suggestRecipients : [] as $field) {
            $related = $this->relatedFromField($record, $field);

            if ($related instanceof Model) {
                $items->push($related);
            }
        }

        $messages = Message::query()->forSubject($record)->get(['to_recipients', 'cc_recipients', 'mentioned']);

        foreach ($messages as $message) {
            foreach ([...($message->to_recipients ?? []), ...($message->cc_recipients ?? []), ...($message->mentioned ?? [])] as $ref) {
                $model = ActorRef::find($ref);

                if ($model instanceof Model) {
                    $items->push($model);
                }
            }
        }

        return $items->unique(fn (Model $model): string => ActorRef::key($model))->values();
    }

    public function scheduleActivity(
        Model $record,
        string $type,
        mixed $due = null,
        ?Model $assignee = null,
        ?string $summary = null,
        ?string $note = null,
        bool $complete = false,
        ?string $feedback = null,
        array $attachments = [],
    ): Activity {
        $activityType = ActivityType::findFor($type, $record->getMorphClass());

        if ($activityType === null) {
            throw ValidationException::withMessages(['type' => 'Unknown activity type.']);
        }

        $assignee ??= Auth::user() instanceof Model ? Auth::user() : null;
        $dueAt = $this->dueDate($due, $activityType);

        $activity = Activity::query()->create([
            'subject_type' => $record->getMorphClass(),
            'subject_id' => $record->getKey(),
            'activity_type_id' => $activityType->id,
            'summary' => $summary ?: $activityType->name,
            'note' => $note ?: $activityType->default_note,
            'due_at' => $dueAt,
            'assignee_type' => $assignee?->getMorphClass(),
            'assignee_id' => $assignee?->getKey(),
            'requester_type' => Auth::user() instanceof Model ? Auth::user()->getMorphClass() : null,
            'requester_id' => Auth::user() instanceof Model ? Auth::user()->getKey() : null,
            'status' => 'open',
        ]);

        foreach ($attachments as $file) {
            $this->attach($record, $file, null, Auth::user() instanceof Model ? Auth::user() : null);
        }

        if ($complete) {
            $this->completeActivity($activity, $feedback, $attachments);
        }

        return $activity->refresh();
    }

    /**
     * @param  array<int, mixed>  $attachments
     */
    public function completeActivity(Activity $activity, ?string $feedback = null, array $attachments = []): Message
    {
        $record = $activity->subject;
        $activity->loadMissing('type');

        if ($record instanceof Model) {
            foreach ($attachments as $file) {
                $this->attach($record, $file, null, Auth::user() instanceof Model ? Auth::user() : null);
            }
        }

        $activity->forceFill([
            'status' => 'done',
            'completed_at' => now(),
            'feedback' => $feedback,
        ])->save();

        $body = trim(implode("\n", array_filter([
            $activity->type?->name,
            $activity->summary,
            $feedback,
        ])));

        if (! $record instanceof Model) {
            $message = new Message;
            $message->forceFill([
                'uuid' => (string) Str::uuid(),
                'subject_type' => 'unattached',
                'subject_id' => 0,
                'kind' => 'system',
                'body' => $this->sanitizer->clean($body !== '' ? $body : 'Activity done'),
                'record_label' => $activity->summary,
            ]);
            $message->save();
            $activity->update(['message_id' => $message->id]);

            return $message;
        }

        $posted = $this->post(
            $record,
            $body !== '' ? $body : 'Activity done',
            kind: 'system',
            subtype: 'activities',
            authorize: false,
            notify: false,
        );

        if ($posted instanceof Message) {
            $activity->update(['message_id' => $posted->id]);
        }

        return $posted instanceof Message ? $posted : throw new \RuntimeException('Activity completion did not post a message.');
    }

    public function rescheduleActivity(Activity $activity, mixed $due): Activity
    {
        $activity->update([
            'due_at' => $this->dueDate($due, $activity->type),
            'status' => 'open',
            'completed_at' => null,
            'cancelled_at' => null,
        ]);

        return $activity->refresh();
    }

    public function cancelActivity(Activity $activity): void
    {
        $activity->update([
            'status' => 'cancelled',
            'cancelled_at' => now(),
        ]);
    }

    /**
     * @return Collection<int, Activity>
     */
    public function launchPlan(Model $record, string $key): Collection
    {
        $configuration = $this->configuration($record);
        $lines = $configuration?->activityPlans[$key] ?? null;

        if ($lines === null) {
            $plan = ActivityPlan::query()
                ->where('key', $key)
                ->whereIn('subject_type', [$record->getMorphClass(), ''])
                ->with('lines')
                ->first();

            $lines = $plan === null
                ? []
                : $plan->lines->map(fn (ActivityPlanLine $line): array => [
                    'type' => $line->type_key,
                    'delay' => $line->delay,
                    'summary' => $line->summary,
                ])->all();
        }

        $activities = collect();

        foreach ($lines as $line) {
            $activities->push($this->scheduleActivity(
                $record,
                $line['type'],
                due: $line['delay'] ?? null,
                summary: $line['summary'] ?? null,
            ));
        }

        return $activities;
    }

    public function syncPlans(Model $record): void
    {
        $configuration = $this->configuration($record);

        foreach ($configuration !== null ? $configuration->activityPlans : [] as $key => $lines) {
            $plan = ActivityPlan::query()->updateOrCreate(
                ['key' => $key, 'subject_type' => $record->getMorphClass()],
                ['name' => Str::headline($key)],
            );

            $plan->lines()->delete();

            foreach (array_values($lines) as $index => $line) {
                $plan->lines()->create([
                    'type_key' => $line['type'],
                    'delay' => $line['delay'],
                    'summary' => $line['summary'],
                    'sort' => $index,
                ]);
            }
        }
    }

    public function sendTemplate(Model $record, string $templateKey, bool $authorize = true): Message
    {
        $template = Template::findFor($templateKey, $record->getMorphClass());

        if ($template === null) {
            throw ValidationException::withMessages(['template' => 'Unknown template.']);
        }

        $body = $this->renderTemplate((string) $template->body, $record);
        $subject = $this->renderTemplate((string) ($template->mail_subject ?: Chatter::recordLabel($record)), $record);

        $posted = $this->post(
            $record,
            $body,
            recipients: $this->followers($record)->all(),
            subject: $subject,
            kind: 'email',
            authorize: $authorize,
        );

        return $posted instanceof Message ? $posted : throw new \RuntimeException('Template send was scheduled unexpectedly.');
    }

    public function renderTemplate(string $template, Model $record): string
    {
        $rendered = preg_replace_callback('/\{\{\s*\$record->([A-Za-z0-9_]+)\s*\}\}/', function (array $matches) use ($record): string {
            $value = $record->getAttribute($matches[1]);

            return is_scalar($value) ? (string) $value : '';
        }, $template);

        if (str_contains($template, '@') || str_contains($template, '{!!')) {
            return (string) $rendered;
        }

        try {
            return Blade::render($template, ['record' => $record]);
        } catch (\Throwable) {
            return (string) $rendered;
        }
    }

    public function attach(Model $record, mixed $file, ?Message $message = null, ?Model $uploader = null): Attachment
    {
        if ($file instanceof Attachment) {
            if ($message !== null && $file->message_id === null) {
                $file->update(['message_id' => $message->id]);
            }

            return $file;
        }

        $disk = config('filesystems.default', 'local');
        $uuid = (string) Str::uuid();

        if ($file instanceof UploadedFile) {
            $name = $file->getClientOriginalName();
            $mime = $file->getClientMimeType();
            $size = $file->getSize() ?: 0;
            $path = $file->storeAs('chatter/'.$uuid, $name, $disk);
        } elseif (is_array($file)) {
            $name = (string) ($file['name'] ?? 'file');
            $mime = $file['mime'] ?? null;
            $contents = $file['contents'] ?? '';
            $path = 'chatter/'.$uuid.'/'.$name;
            Storage::disk($disk)->put($path, $contents);
            $size = strlen((string) $contents);
        } else {
            throw new \InvalidArgumentException('Unsupported attachment.');
        }

        $isPrimary = false;
        $configuration = $this->configuration($record);

        if ($configuration?->primaryAttachment) {
            $isPrimary = ! Attachment::query()
                ->where('subject_type', $record->getMorphClass())
                ->where('subject_id', $record->getKey())
                ->where('is_primary', true)
                ->exists();
        }

        return Attachment::query()->create([
            'uuid' => $uuid,
            'subject_type' => $record->getMorphClass(),
            'subject_id' => $record->getKey(),
            'message_id' => $message?->id,
            'disk' => $disk,
            'path' => $path,
            'name' => $name,
            'mime' => $mime,
            'size' => $size,
            'uploader_type' => $uploader?->getMorphClass(),
            'uploader_id' => $uploader?->getKey(),
            'is_primary' => $isPrimary,
        ]);
    }

    public function editMessage(Message $message, string $body): Message
    {
        $user = Auth::user();

        if (! $this->authorizer->canEditMessage($user, $message)) {
            throw new AccessDeniedHttpException;
        }

        $message->update([
            'body' => $this->sanitizer->clean($body),
            'edited_at' => now(),
        ]);

        return $message->refresh();
    }

    public function deleteMessage(Message $message): void
    {
        $user = Auth::user();

        if (! $this->authorizer->canDeleteMessage($user, $message)) {
            throw new AccessDeniedHttpException;
        }

        $message->delete();
    }

    public function toggleReaction(Message $message, Model $actor, string $emoji): void
    {
        $existing = $message->reactions()
            ->where('actor_type', $actor->getMorphClass())
            ->where('actor_id', $actor->getKey())
            ->where('emoji', $emoji)
            ->first();

        if ($existing !== null) {
            $existing->delete();

            return;
        }

        $message->reactions()->create([
            'actor_type' => $actor->getMorphClass(),
            'actor_id' => $actor->getKey(),
            'emoji' => $emoji,
        ]);
    }

    public function togglePin(Message $message): void
    {
        $message->update([
            'pinned_at' => $message->pinned_at === null ? now() : null,
        ]);
    }

    public function ensureSubtypes(?Chatter $configuration): void
    {
        if ($configuration === null || ! Schema::hasTable('chatter_subtypes')) {
            return;
        }

        foreach ($configuration->subtypes as $definition) {
            $parentId = null;

            if ($definition->parentKey !== null) {
                $parentId = Subtype::findFor($definition->parentKey, $configuration->model)?->id;
            }

            Subtype::query()->updateOrCreate(
                ['key' => $definition->key, 'subject_type' => $configuration->model],
                [
                    'name' => $definition->name,
                    'description' => $definition->description,
                    'internal' => $definition->internal,
                    'is_default' => $definition->default,
                    'sequence' => $definition->sequence,
                    'hidden' => $definition->hidden,
                    'parent_id' => $parentId,
                    'relation_field' => $definition->relationField,
                ],
            );
        }
    }

    /**
     * @param  array<int, mixed>  $models
     * @return array<int, string>
     */
    public function blacklistedEmails(array $models): array
    {
        $emails = [];

        foreach ($models as $model) {
            if (! $model instanceof Model) {
                continue;
            }

            $email = ActorRef::email($model);

            if ($email !== null && Blacklist::contains($email)) {
                $emails[] = $email;
            }
        }

        return $emails;
    }

    protected function guardPost(Model $record, string $kind): void
    {
        $user = Auth::user();

        if ($user === null) {
            return;
        }

        $allowed = $kind === 'note'
            ? $this->authorizer->canPostNote($user, $record)
            : $this->authorizer->canPost($user, $record);

        if (! $allowed) {
            throw new AccessDeniedHttpException;
        }

        $key = 'chatter-post:'.$user->getAuthIdentifier();
        $limit = (int) config('chatter.rate_limit', 30);

        if (RateLimiter::tooManyAttempts($key, $limit)) {
            throw ValidationException::withMessages([
                'body' => 'Too many messages. Try again shortly.',
            ]);
        }

        RateLimiter::hit($key, 60);
    }

    protected function defaultSubtypeKey(string $kind): string
    {
        return match ($kind) {
            'note' => 'note',
            'system' => 'note',
            default => 'discussions',
        };
    }

    protected function subtypeFor(Model $record, string $key): ?Subtype
    {
        $configuration = $this->configuration($record);
        $this->ensureSubtypes($configuration);

        return Subtype::findFor($key, $record->getMorphClass());
    }

    protected function trackingSubtype(Model $record, Chatter $configuration): Subtype
    {
        $before = $record->getOriginal();

        foreach ($configuration->subtypes as $definition) {
            if ($definition->when instanceof \Closure && ($definition->when)($record, $before)) {
                return $this->subtypeFor($record, $definition->key) ?? $this->subtypeFor($record, 'note');
            }
        }

        return $this->subtypeFor($record, 'note') ?? throw new \RuntimeException('The note subtype is missing.');
    }

    protected function subscribeUserFields(Model $record, Chatter $configuration, bool $onlyChanged = false): void
    {
        foreach ($configuration->subscribeUsers as $field) {
            if ($onlyChanged && ! $record->wasChanged($field)) {
                continue;
            }

            $user = $this->relatedFromField($record, $field);

            if ($user instanceof Model) {
                $this->subscribe($record, $user);
            }
        }
    }

    protected function inheritFromParents(Model $record, Chatter $configuration): void
    {
        foreach ($configuration->inheritance as $rule) {
            $parent = $record->getAttribute($rule['relation']);

            if (! $parent instanceof Model && method_exists($record, $rule['relation'])) {
                $related = $record->{$rule['relation']};

                $parent = $related instanceof Model ? $related : null;
            }

            if (! $parent instanceof Model) {
                continue;
            }

            foreach ($this->followers($parent) as $actor) {
                $this->subscribe($record, $actor, $rule['subtypes'], cascade: false);
            }
        }
    }

    /**
     * @param  array<int, string>  $subtypeKeys
     */
    protected function cascadeFollowerToChildren(Model $parent, Model $actor, array $subtypeKeys): void
    {
        foreach (ChatterRegistry::all() as $childClass => $configuration) {
            foreach ($configuration->inheritance as $rule) {
                if (! class_exists($childClass)) {
                    continue;
                }

                /** @var Model $probe */
                $probe = new $childClass;

                if (! method_exists($probe, $rule['relation'])) {
                    continue;
                }

                $relation = $probe->{$rule['relation']}();

                if (! $relation instanceof Relation) {
                    continue;
                }

                if ($relation->getRelated()::class !== $parent::class && $relation->getRelated()->getMorphClass() !== $parent->getMorphClass()) {
                    continue;
                }

                $children = $childClass::query()->where($rule['foreignKey'], $parent->getKey())->get();

                foreach ($children as $child) {
                    $keys = $rule['subtypes'] !== [] ? $rule['subtypes'] : $subtypeKeys;
                    $this->subscribe($child, $actor, $keys, cascade: false);
                }
            }
        }
    }

    protected function relatedFromField(Model $record, string $field): ?Model
    {
        if (str_ends_with($field, '_id')) {
            $relation = Str::beforeLast($field, '_id');

            if (method_exists($record, $relation)) {
                $value = $record->{$relation};

                if ($value instanceof Model) {
                    return $value;
                }
            }

            $id = $record->getAttribute($field);
            $userModel = config('auth.providers.users.model');

            if ($id && is_string($userModel) && class_exists($userModel)) {
                $user = $userModel::query()->find($id);

                return $user instanceof Model ? $user : null;
            }
        }

        $value = $record->getAttribute($field);

        return $value instanceof Model ? $value : null;
    }

    /**
     * @return array<int, string>
     */
    protected function defaultSubscriptionKeys(Model $record): array
    {
        return Subtype::query()
            ->where('is_default', true)
            ->where('internal', false)
            ->whereIn('subject_type', [$record->getMorphClass(), ''])
            ->pluck('key')
            ->all();
    }

    protected function dueDate(mixed $due, ?ActivityType $type): CarbonInterface
    {
        if ($due instanceof CarbonInterface) {
            return $due;
        }

        if (is_string($due) && preg_match('/^(\d+)\s+(minute|hour|day|week|month)s?$/', trim($due), $matches) === 1) {
            $count = (int) $matches[1];

            return match ($matches[2]) {
                'minute' => now()->addMinutes($count),
                'hour' => now()->addHours($count),
                'week' => now()->addWeeks($count),
                'month' => now()->addMonths($count),
                default => now()->addDays($count),
            };
        }

        if (is_string($due) && trim($due) !== '') {
            $normalized = strtolower(trim($due));

            if ($normalized === 'today') {
                return now()->endOfDay();
            }

            if ($normalized === 'tomorrow') {
                return now()->addDay()->endOfDay();
            }

            if ($normalized === 'next week') {
                return now()->addWeek()->startOfDay();
            }

            return Carbon::parse($due);
        }

        $count = $type !== null ? $type->delay_count : 0;
        $unit = $type !== null ? $type->delay_unit : 'days';

        return match ($unit) {
            'hours' => now()->addHours($count),
            'weeks' => now()->addWeeks($count),
            default => now()->addDays($count),
        };
    }

    /**
     * @param  array<int, Model>  $models
     * @return array<int, Model>
     */
    protected function uniqueModels(array $models): array
    {
        $unique = [];

        foreach ($models as $model) {
            if ($model instanceof Model) {
                $unique[ActorRef::key($model)] = $model;
            }
        }

        return array_values($unique);
    }

    /**
     * @param  array<int, Model>  $recipients
     */
    protected function dispatchChannel(Message $message, array $recipients): void
    {
        if (! in_array($message->kind, ['sms', 'whatsapp'], true)) {
            return;
        }

        foreach (ChatterSettings::$channels as $channelClass) {
            $channel = app($channelClass);

            if (! $channel instanceof ChatterChannel || $channel->key() !== $message->kind) {
                continue;
            }

            foreach ($recipients as $recipient) {
                $channel->send($message, $recipient);
            }
        }
    }

    protected function broadcast(Model $record): void
    {
        if (! ChatterChannels::broadcastingEnabled()) {
            return;
        }

        event(new ChatterUpdated(ChatterChannels::name($record)));
    }
}
