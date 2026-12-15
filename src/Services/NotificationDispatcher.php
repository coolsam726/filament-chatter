<?php

declare(strict_types=1);

namespace Coolsam\Chatter\Services;

use Coolsam\Chatter\Mail\ChatterMessageMail;
use Coolsam\Chatter\Models\Blacklist;
use Coolsam\Chatter\Models\ChatterNotification;
use Coolsam\Chatter\Models\Follower;
use Coolsam\Chatter\Models\Message;
use Coolsam\Chatter\Models\Preference;
use Coolsam\Chatter\Support\ActorRef;
use Filament\Notifications\Notification as FilamentNotification;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Mail;
use Throwable;

class NotificationDispatcher
{
    /**
     * @param  array<int, Model>  $explicit
     * @param  array<int, Model>  $mentions
     * @param  array<int, Model>  $cc
     */
    public function fanout(Message $message, array $explicit = [], array $mentions = [], array $cc = []): void
    {
        $message->loadMissing('subtype', 'subject', 'author');

        $recipients = [];

        $internal = (bool) ($message->subtype?->internal);

        if (! $internal && $message->subject instanceof Model) {
            $followers = Follower::query()
                ->forSubject($message->subject)
                ->with('subtypes', 'actor')
                ->get();

            foreach ($followers as $follower) {
                if (! $follower->actor instanceof Model) {
                    continue;
                }

                $subscribed = $message->subtype_id !== null
                    && $follower->subtypes->contains('id', $message->subtype_id);

                if ($subscribed) {
                    $recipients[ActorRef::key($follower->actor)] = $follower->actor;
                }
            }
        }

        foreach ([...$explicit, ...$mentions, ...$cc] as $actor) {
            if ($actor instanceof Model) {
                $recipients[ActorRef::key($actor)] = $actor;
            }
        }

        if ($message->author instanceof Model) {
            unset($recipients[ActorRef::key($message->author)]);
        }

        $rows = [];

        foreach ($recipients as $recipient) {
            $rows[] = $this->deliver($message, $recipient);
        }

        $this->flushMail($rows);
    }

    /**
     * @param  array<int, ChatterNotification>  $rows
     */
    protected function flushMail(array $rows): void
    {
        $mailRows = array_values(array_filter(
            $rows,
            fn (ChatterNotification $row): bool => $row->channel === 'mail' && $row->status === 'pending',
        ));

        $threshold = (int) config('chatter.immediate_threshold', 50);
        $forceQueue = (bool) config('chatter.force_queue', false);
        $queue = $forceQueue || count($mailRows) >= $threshold;

        foreach ($mailRows as $row) {
            $recipient = $row->recipient;

            if (! $recipient instanceof Model) {
                $row->update(['status' => 'failed', 'failure_reason' => 'Missing recipient.']);

                continue;
            }

            $email = ActorRef::email($recipient);

            if ($email === null) {
                $row->update(['status' => 'failed', 'failure_reason' => 'Recipient has no email address.']);

                continue;
            }

            try {
                $mail = Mail::to($email);

                if ($queue) {
                    $mail->queue(new ChatterMessageMail($row));
                } else {
                    $mail->send(new ChatterMessageMail($row));
                }

                $row->update(['status' => 'sent']);
            } catch (Throwable $exception) {
                $row->update([
                    'status' => 'failed',
                    'failure_reason' => $exception->getMessage(),
                ]);
            }
        }
    }

    protected function deliver(Message $message, Model $recipient): ChatterNotification
    {
        $email = ActorRef::email($recipient);
        $channel = $this->channel($recipient);
        $status = 'pending';
        $reason = null;

        if ($email !== null && Blacklist::contains($email)) {
            $status = 'failed';
            $reason = 'Recipient is blacklisted.';
            $channel = 'mail';
        }

        $row = ChatterNotification::query()->create([
            'message_id' => $message->id,
            'recipient_type' => $recipient->getMorphClass(),
            'recipient_id' => $recipient->getKey(),
            'channel' => $channel,
            'status' => $status,
            'failure_reason' => $reason,
        ]);

        if ($status === 'failed') {
            return $row;
        }

        if ($channel === 'database' && $recipient instanceof Authenticatable) {
            try {
                FilamentNotification::make()
                    ->title($message->record_label ?: __('filament-chatter::chatter.notifications.chatter'))
                    ->body(trim(strip_tags((string) $message->body)))
                    ->sendToDatabase($recipient);

                $row->update(['status' => 'sent']);
            } catch (Throwable $exception) {
                $row->update([
                    'status' => 'failed',
                    'failure_reason' => $exception->getMessage(),
                ]);
            }
        }

        return $row->refresh();
    }

    protected function channel(Model $recipient): string
    {
        $preference = Preference::query()
            ->where('user_type', $recipient->getMorphClass())
            ->where('user_id', $recipient->getKey())
            ->first();

        if ($preference !== null) {
            return $preference->channel;
        }

        if ($recipient instanceof Authenticatable) {
            return 'database';
        }

        return ActorRef::email($recipient) !== null ? 'mail' : 'database';
    }

    public function recordBounce(int $notificationId, string $reason): void
    {
        $notification = ChatterNotification::query()->find($notificationId);

        if ($notification === null) {
            return;
        }

        $notification->update([
            'status' => 'bounced',
            'failure_reason' => $reason,
            'bounce_count' => $notification->bounce_count + 1,
        ]);
    }
}
