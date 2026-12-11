<?php

declare(strict_types=1);

namespace Coolsam\Chatter\Mail;

use Coolsam\Chatter\Chatter\ChatterRegistry;
use Coolsam\Chatter\Chatter\ChatterSettings;
use Coolsam\Chatter\Models\ChatterNotification;
use Coolsam\Chatter\Models\Preference;
use Coolsam\Chatter\Services\ChatterAuthorizer;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\URL;

class ChatterMessageMail extends Mailable
{
    use Queueable;
    use SerializesModels;

    public function __construct(public ChatterNotification $notification) {}

    public function envelope(): Envelope
    {
        $message = $this->notification->message;
        $domain = ChatterSettings::$mailDomain ?: config('chatter.mail_domain') ?: 'localhost';
        $reply = 'reply+'.$message->uuid.'@'.$domain;

        return new Envelope(
            subject: $message->mail_subject ?: ($message->record_label ?: 'Update'),
            replyTo: [new Address($reply)],
        );
    }

    public function content(): Content
    {
        $notification = $this->notification->loadMissing('message.subject', 'message.author', 'recipient');
        $message = $notification->message;
        $recipient = $notification->recipient;
        $group = $this->group($recipient);
        $signature = null;

        if ($message->author instanceof Model) {
            $preference = Preference::query()
                ->where('user_type', $message->author->getMorphClass())
                ->where('user_id', $message->author->getKey())
                ->first();

            if ($preference?->include_signature && filled($preference->signature)) {
                $signature = $preference->signature;
            }
        }

        return new Content(
            view: 'chatter::mail.message',
            with: [
                'chatterMessage' => $message,
                'buttons' => $this->buttons($message, $recipient, $group),
                'signature' => $signature,
            ],
        );
    }

    /**
     * @return array<int, array{title: string, url: string}>
     */
    protected function buttons($message, ?Model $recipient, string $group): array
    {
        if (! $recipient instanceof Model) {
            return [];
        }

        $parameters = [
            'message' => $message->id,
            'recipient' => $recipient->getMorphClass().'|'.$recipient->getKey(),
        ];

        $buttons = [];

        if ($group === 'internal') {
            $buttons[] = ['title' => 'View', 'url' => URL::signedRoute('chatter.email.view', $parameters)];
            $buttons[] = ['title' => 'Follow', 'url' => URL::signedRoute('chatter.email.follow', $parameters)];
            $buttons[] = ['title' => 'Unfollow', 'url' => URL::signedRoute('chatter.email.unfollow', $parameters)];
        }

        $configuration = $message->subject instanceof Model
            ? ChatterRegistry::get($message->subject)
            : null;

        $extra = $configuration?->notificationActions[$group] ?? [];

        if (ChatterSettings::$notificationActions instanceof \Closure && $message->subject instanceof Model) {
            $fromPlugin = (ChatterSettings::$notificationActions)($message, $group, $recipient);
            if (is_array($fromPlugin)) {
                $extra = [...$extra, ...$fromPlugin];
            }
        }

        foreach ($extra as $action) {
            $url = $action['url'];
            $buttons[] = [
                'title' => $action['title'],
                'url' => $url instanceof \Closure ? (string) $url($message->subject, $recipient) : (string) $url,
            ];
        }

        return $buttons;
    }

    protected function group(?Model $recipient): string
    {
        if (! $recipient instanceof Authenticatable) {
            return 'contact';
        }

        return app(ChatterAuthorizer::class)->isInternal($recipient) ? 'internal' : 'portal';
    }
}
