<?php

declare(strict_types=1);

namespace Coolsam\Chatter\Chatter;

use Carbon\CarbonInterface;
use Coolsam\Chatter\Models\Activity;
use Coolsam\Chatter\Models\Attachment;
use Coolsam\Chatter\Models\Follower;
use Coolsam\Chatter\Models\Message;
use Coolsam\Chatter\Models\ScheduledMessage;
use Coolsam\Chatter\Services\ChatterAuthorizer;
use Coolsam\Chatter\Services\ChatterService;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

class ChatterThread
{
    public function __construct(
        protected Model $record,
        protected ChatterService $service,
        protected ChatterAuthorizer $authorizer,
    ) {}

    /**
     * @param  array<int, Model>  $recipients
     * @param  array<int, mixed>  $attachments
     * @param  array<int, Model>  $cc
     * @param  array<int, Model>  $mentions
     */
    public function post(
        string $body,
        array $recipients = [],
        array $attachments = [],
        ?string $subject = null,
        array $cc = [],
        array $mentions = [],
        ?Message $parent = null,
        ?CarbonInterface $scheduledAt = null,
        string $kind = 'comment',
        ?Model $author = null,
        ?string $emailFrom = null,
        bool $authorize = true,
        ?string $subtype = null,
    ): Message | ScheduledMessage {
        return $this->service->post(
            $this->record,
            $body,
            recipients: $recipients,
            cc: $cc,
            mentions: $mentions,
            attachments: $attachments,
            subject: $subject,
            parent: $parent,
            kind: $kind,
            subtype: $subtype,
            author: $author,
            scheduledAt: $scheduledAt,
            emailFrom: $emailFrom,
            authorize: $authorize,
        );
    }

    /**
     * @param  array<int, Model>  $recipients
     * @param  array<int, Model>  $mentions
     * @param  array<int, mixed>  $attachments
     */
    public function note(string $body, array $recipients = [], array $mentions = [], array $attachments = []): Message
    {
        return $this->service->note($this->record, $body, $recipients, $mentions, $attachments);
    }

    /**
     * @param  array<int, string>  $subtypes
     */
    public function subscribe(Model $actor, array $subtypes = [], bool $notify = false): Follower
    {
        $follower = $this->service->subscribe($this->record, $actor, $subtypes);

        if ($notify) {
            $this->post(
                'You are following '.Chatter::recordLabel($this->record),
                recipients: [$actor],
                kind: 'comment',
                authorize: false,
            );
        }

        return $follower;
    }

    public function unsubscribe(Model $actor): void
    {
        $this->service->unsubscribe($this->record, $actor);
    }

    public function scheduleActivity(
        string $type,
        mixed $due = null,
        ?Model $assignee = null,
        ?string $summary = null,
        ?string $note = null,
    ): Activity {
        return $this->service->scheduleActivity($this->record, $type, $due, $assignee, $summary, $note);
    }

    /**
     * @param  array<int, mixed>  $attachments
     */
    public function completeActivity(Activity $activity, ?string $feedback = null, array $attachments = []): Message
    {
        return $this->service->completeActivity($activity, $feedback, $attachments);
    }

    public function rescheduleActivity(Activity $activity, mixed $due): Activity
    {
        return $this->service->rescheduleActivity($activity, $due);
    }

    public function launchPlan(string $key): Collection
    {
        return $this->service->launchPlan($this->record, $key);
    }

    /**
     * @return Collection<int, Model>
     */
    public function followers(): Collection
    {
        return $this->service->followers($this->record);
    }

    /**
     * @return Collection<int, Model>
     */
    public function suggestedRecipients(): Collection
    {
        return $this->service->suggestedRecipients($this->record);
    }

    public function messages(?Authenticatable $user = null, bool $publicOnly = false): Builder
    {
        $user ??= auth()->user();
        $query = Message::query()
            ->forSubject($this->record)
            ->with(['author', 'subtype', 'trackingValues', 'reactions', 'attachments', 'linkPreviews', 'notifications', 'activity.type'])
            ->latest('id');

        if ($publicOnly || ! $this->authorizer->canViewInternal($user, $this->record)) {
            $query->publicOnly();
        }

        return $query;
    }

    public function attach(mixed $file, ?Message $message = null): Attachment
    {
        $uploader = auth()->user();

        return $this->service->attach(
            $this->record,
            $file,
            $message,
            $uploader instanceof Model ? $uploader : null,
        );
    }

    public function sendTemplate(string $templateKey): Message
    {
        return $this->service->sendTemplate($this->record, $templateKey);
    }

    public function record(): Model
    {
        return $this->record;
    }
}
