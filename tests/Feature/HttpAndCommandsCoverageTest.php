<?php

declare(strict_types=1);

namespace Coolsam\Chatter\Tests\Feature;

use Coolsam\Chatter\Mail\ChatterMessageMail;
use Coolsam\Chatter\Models\ChatterNotification;
use Coolsam\Chatter\Models\Preference;
use Coolsam\Chatter\Tests\Models\Contact;
use Coolsam\Chatter\Tests\Models\Order;
use Coolsam\Chatter\Tests\Models\User;
use Coolsam\Chatter\Tests\TestCase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

class HttpAndCommandsCoverageTest extends TestCase
{
    public function test_email_action_controller_follow_unfollow_and_view(): void
    {
        $user = User::query()->create([
            'name' => 'Mail User',
            'email' => 'mail-user@example.com',
            'is_internal' => true,
            'can_view' => true,
            'can_update' => true,
        ]);
        $order = Order::query()->create(['reference' => 'MAIL-1', 'status' => 'draft']);
        $this->actingAs($user);
        $message = $order->chatter()->post('hello mail');

        $recipient = $user->getMorphClass().'|'.$user->id;

        $viewUrl = URL::signedRoute('chatter.email.view', [
            'message' => $message->id,
            'recipient' => $recipient,
        ]);
        $this->get($viewUrl)->assertRedirect();

        $followUrl = URL::signedRoute('chatter.email.follow', [
            'message' => $message->id,
            'recipient' => $recipient,
        ]);
        $this->get($followUrl)->assertRedirect();

        $unfollowUrl = URL::signedRoute('chatter.email.unfollow', [
            'message' => $message->id,
            'recipient' => $recipient,
        ]);
        $this->get($unfollowUrl)->assertRedirect();

        $this->get(URL::route('chatter.email.view', ['message' => $message->id]))
            ->assertForbidden();
    }

    public function test_inbound_email_controller_and_console_commands(): void
    {
        config(['chatter.inbound_token' => 'secret-token']);

        $this->post('/chatter/inbound-email', [], [
            'HTTP_X-Chatter-Token' => 'wrong',
        ])->assertForbidden();

        $this->call('POST', '/chatter/inbound-email', server: [
            'HTTP_X-Chatter-Token' => 'secret-token',
            'CONTENT_TYPE' => 'message/rfc822',
        ], content: 'not-a-mime')->assertOk();

        $user = User::query()->create([
            'name' => 'Bounce',
            'email' => 'bounce@example.com',
            'is_internal' => true,
            'can_view' => true,
            'can_update' => true,
        ]);
        $order = Order::query()->create(['reference' => 'INB-1', 'status' => 'draft']);
        $this->actingAs($user);
        $message = $order->chatter()->post('notify me', recipients: [$user]);
        $notification = ChatterNotification::query()->firstOrCreate(
            [
                'message_id' => $message->id,
                'recipient_type' => $user->getMorphClass(),
                'recipient_id' => $user->getKey(),
            ],
            [
                'channel' => 'mail',
                'status' => 'pending',
            ],
        );

        $this->post('/chatter/bounces', [
            'notification' => $notification->id,
            'reason' => 'mailbox full',
        ], [
            'HTTP_X-Chatter-Token' => 'secret-token',
        ])->assertOk();

        $path = storage_path('framework/testing-mime-'.Str::random(6).'.eml');
        file_put_contents($path, "From: someone@example.com\nSubject: Hi\n\nBody");
        Artisan::call('chatter:ingest-email', ['path' => $path]);
        Artisan::call('chatter:ingest-email', ['path' => storage_path('missing-mime.eml')]);
        @unlink($path);

        Artisan::call('chatter:send-scheduled');
        $this->assertSame(0, Artisan::call('chatter:send-scheduled'));
    }

    public function test_chatter_message_mail_builds_envelope_and_content(): void
    {
        $user = User::query()->create([
            'name' => 'Author',
            'email' => 'author@example.com',
            'is_internal' => true,
            'can_view' => true,
            'can_update' => true,
        ]);
        $contact = Contact::query()->create(['name' => 'Reader', 'email' => 'reader@example.com']);
        $order = Order::query()->create(['reference' => 'MAILABLE-1', 'status' => 'draft']);
        $this->actingAs($user);

        Preference::query()->create([
            'user_type' => $user->getMorphClass(),
            'user_id' => $user->getKey(),
            'include_signature' => true,
            'signature' => 'Thanks',
            'channel' => 'mail',
        ]);

        $message = $order->chatter()->post('mailable body', recipients: [$user, $contact]);
        $notification = ChatterNotification::query()->create([
            'message_id' => $message->id,
            'recipient_type' => $user->getMorphClass(),
            'recipient_id' => $user->getKey(),
            'channel' => 'mail',
            'status' => 'pending',
        ]);

        $mailable = new ChatterMessageMail($notification);
        $envelope = $mailable->envelope();
        $this->assertNotSame('', $envelope->subject);
        $content = $mailable->content();
        $this->assertSame('chatter::mail.message', $content->view);

        $contactNotification = ChatterNotification::query()->create([
            'message_id' => $message->id,
            'recipient_type' => $contact->getMorphClass(),
            'recipient_id' => $contact->getKey(),
            'channel' => 'mail',
            'status' => 'pending',
        ]);
        $contactMail = new ChatterMessageMail($contactNotification);
        $this->assertSame('chatter::mail.message', $contactMail->content()->view);
    }

    public function test_email_view_falls_back_to_body_without_auth(): void
    {
        $user = User::query()->create([
            'name' => 'Ghost',
            'email' => 'ghost@example.com',
            'is_internal' => true,
            'can_view' => true,
            'can_update' => true,
        ]);
        $order = Order::query()->create(['reference' => 'FALLBACK-1', 'status' => 'draft']);
        $this->actingAs($user);
        $message = $order->chatter()->post('plain body');
        auth()->logout();

        $url = URL::signedRoute('chatter.email.view', [
            'message' => $message->id,
            'recipient' => $user->getMorphClass().'|'.$user->id,
        ]);

        $this->get($url)->assertOk()->assertSee('plain body');
    }
}
