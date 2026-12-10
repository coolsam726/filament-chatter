<?php

declare(strict_types=1);

namespace FilamentChatter\Tests\Feature;

use FilamentChatter\Chatter\Chatter;
use FilamentChatter\Chatter\ChatterRegistry;
use FilamentChatter\Livewire\ChatterPanel;
use FilamentChatter\Chatter\ChatterSettings;
use FilamentChatter\Mail\ChatterMessageMail;
use FilamentChatter\Models\Activity;
use FilamentChatter\Models\Blacklist;
use FilamentChatter\Models\ChatterNotification;
use FilamentChatter\Models\LinkPreview;
use FilamentChatter\Models\Message;
use FilamentChatter\Services\ChatterService;
use FilamentChatter\Tests\Models\Contact;
use FilamentChatter\Tests\Models\Order;
use FilamentChatter\Tests\Models\Project;
use FilamentChatter\Tests\Models\Ticket;
use FilamentChatter\Tests\Models\User;
use FilamentChatter\Tests\TestCase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

class ChatterTest extends TestCase
{
    public function test_notes_are_hidden_from_people_who_are_not_internal(): void
    {
        $staff = User::query()->create([
            'name' => 'Staff',
            'email' => 'staff@example.com',
            'is_internal' => true,
            'can_view' => true,
            'can_update' => true,
        ]);
        $portal = User::query()->create([
            'name' => 'Portal',
            'email' => 'portal@example.com',
            'is_internal' => false,
            'can_view' => true,
            'can_update' => false,
        ]);
        $order = Order::query()->create(['reference' => 'SO-1', 'status' => 'draft']);

        $this->actingAs($staff);
        $order->chatter()->post('Visible to the customer');
        $note = $order->chatter()->note('<p>Internal <span data-type="mention" data-id="user:'.$staff->id.'" data-label="Staff">@Staff</span></p>');

        $this->assertStringContainsString('data-id="user:'.$staff->id.'"', $note->body);

        $portalMessages = $order->chatter()->messages($portal)->pluck('kind');

        $this->assertTrue($portalMessages->contains('comment'));
        $this->assertFalse($portalMessages->contains('note'));
        $this->assertTrue($order->chatter()->messages($staff)->pluck('kind')->contains('note'));
    }

    public function test_a_mention_on_a_note_notifies_that_person_and_not_other_followers(): void
    {
        Mail::fake();

        $staff = User::query()->create([
            'name' => 'Staff',
            'email' => 'staff@example.com',
            'is_internal' => true,
            'can_view' => true,
            'can_update' => true,
        ]);
        $follower = User::query()->create([
            'name' => 'Follower',
            'email' => 'follower@example.com',
            'is_internal' => true,
            'can_view' => true,
            'can_update' => true,
        ]);
        $contact = Contact::query()->create([
            'name' => 'Ada',
            'email' => 'ada@example.com',
        ]);
        $order = Order::query()->create(['reference' => 'SO-2', 'status' => 'draft']);
        $order->chatter()->subscribe($follower, subtypes: ['discussions']);

        $this->actingAs($staff);
        $order->chatter()->note(
            '<p>Hi <span data-type="mention" data-id="contact:'.$contact->id.'" data-label="Ada">@Ada</span></p>',
        );

        $this->assertDatabaseHas('chatter_notifications', [
            'recipient_type' => $contact->getMorphClass(),
            'recipient_id' => $contact->id,
            'channel' => 'mail',
            'status' => 'sent',
        ]);
        $this->assertDatabaseMissing('chatter_notifications', [
            'recipient_type' => $follower->getMorphClass(),
            'recipient_id' => $follower->id,
        ]);
        Mail::assertSent(ChatterMessageMail::class, function (ChatterMessageMail $mail) use ($contact): bool {
            return $mail->hasTo($contact->email);
        });
    }

    public function test_one_write_stores_one_tracking_message_for_two_fields(): void
    {
        $order = Order::query()->create([
            'reference' => 'SO-3',
            'status' => 'draft',
            'total' => 10,
            'currency' => 'USD',
        ]);

        $order->update([
            'reference' => 'SO-3B',
            'total' => 25,
        ]);

        $messages = Message::query()->where('kind', 'system')->get();

        $this->assertCount(1, $messages);
        $this->assertSame('SO-3B', $messages->first()->record_label);
        $this->assertCount(2, $messages->first()->trackingValues);
    }

    public function test_a_public_subtype_notifies_only_followers_subscribed_to_it(): void
    {
        $confirmed = User::query()->create([
            'name' => 'Confirmed',
            'email' => 'confirmed@example.com',
            'is_internal' => true,
        ]);
        $discussions = User::query()->create([
            'name' => 'Discussions',
            'email' => 'discussions@example.com',
            'is_internal' => true,
        ]);
        $order = Order::query()->create(['reference' => 'SO-4', 'status' => 'draft']);
        $order->chatter()->subscribe($confirmed, subtypes: ['confirmed']);
        $order->chatter()->subscribe($discussions, subtypes: ['discussions']);

        $order->update(['status' => 'confirmed']);

        $message = Message::query()->where('kind', 'system')->first();

        $this->assertNotNull($message);
        $this->assertSame('confirmed', $message->subtype?->key);
        $this->assertDatabaseHas('chatter_notifications', [
            'message_id' => $message->id,
            'recipient_id' => $confirmed->id,
            'status' => 'sent',
        ]);
        $this->assertDatabaseMissing('chatter_notifications', [
            'message_id' => $message->id,
            'recipient_id' => $discussions->id,
        ]);
    }

    public function test_completing_an_activity_keeps_the_row_and_posts_a_message(): void
    {
        $order = Order::query()->create(['reference' => 'SO-5', 'status' => 'draft']);
        $activity = $order->chatter()->scheduleActivity('call', due: now()->addDay(), summary: 'Call the customer');

        $message = $order->chatter()->completeActivity($activity, 'Reached them');

        $activity->refresh();

        $this->assertNotNull($activity->completed_at);
        $this->assertSame('done', $activity->status);
        $this->assertDatabaseHas('chatter_activities', ['id' => $activity->id]);
        $this->assertSame('activities', $message->subtype?->key);
        $this->assertSame($message->id, $activity->message_id);
        $this->assertInstanceOf(Activity::class, Activity::query()->find($activity->id));
    }

    public function test_attachment_download_follows_the_record_view_ability(): void
    {
        Storage::fake('local');

        $order = Order::query()->create(['reference' => 'SO-6', 'status' => 'draft']);
        $attachment = $order->chatter()->attach([
            'name' => 'note.txt',
            'mime' => 'text/plain',
            'contents' => 'hello',
        ]);
        $viewer = User::query()->create([
            'name' => 'Viewer',
            'email' => 'viewer@example.com',
            'can_view' => true,
        ]);
        $blocked = User::query()->create([
            'name' => 'Blocked',
            'email' => 'blocked-user@example.com',
            'can_view' => false,
        ]);

        $this->actingAs($viewer)
            ->get(route('chatter.attachments.download', $attachment))
            ->assertOk();

        $this->actingAs($blocked)
            ->get(route('chatter.attachments.download', $attachment))
            ->assertForbidden();
    }

    public function test_a_queue_worker_still_tracks_after_the_registry_is_empty(): void
    {
        $order = Order::query()->create(['reference' => 'SO-7', 'status' => 'draft']);

        ChatterRegistry::flush();

        $order->update(['reference' => 'SO-7B']);

        $this->assertTrue(ChatterRegistry::has(Order::class));
        $this->assertSame(1, Message::query()->where('kind', 'system')->count());
    }

    public function test_an_inbound_reply_subscribes_the_external_sender(): void
    {
        $order = Order::query()->create(['reference' => 'SO-8', 'status' => 'draft']);
        $original = $order->chatter()->post('Shipped', authorize: false);

        $raw = implode("\r\n", [
            'From: Ada Lovelace <ada@example.com>',
            'To: reply@example.com',
            'Subject: Re: SO-8',
            'In-Reply-To: '.$original->email_message_id,
            '',
            'Thanks, received.',
        ]);

        $reply = Chatter::ingestEmail($raw);

        $this->assertInstanceOf(Message::class, $reply);
        $this->assertSame($original->id, $reply->parent_id);
        $this->assertTrue(
            $order->chatter()->followers()->contains(
                fn ($actor): bool => $actor instanceof Contact && $actor->email === 'ada@example.com',
            ),
        );
    }

    public function test_an_alias_creates_a_record_from_inbound_mail(): void
    {
        Project::query()->create(['name' => 'Build']);

        $this->assertDatabaseHas('chatter_aliases', [
            'local_part' => 'jobs',
            'target_subject_type' => Ticket::class,
        ]);

        $raw = implode("\r\n", [
            'From: Sam <sam@example.com>',
            'To: jobs@example.com',
            'Subject: Need a ticket',
            '',
            'Please help.',
        ]);

        $message = Chatter::ingestEmail($raw);

        $this->assertInstanceOf(Message::class, $message);
        $this->assertDatabaseHas('tickets', ['name' => 'Need a ticket']);
        $this->assertInstanceOf(Ticket::class, $message->subject);
    }

    public function test_link_previews_skip_private_addresses_and_store_public_titles(): void
    {
        $order = Order::query()->create(['reference' => 'SO-9', 'status' => 'draft']);

        ChatterSettings::$resolveHostIps = fn (): array => ['10.0.0.1'];
        $order->chatter()->post('See http://secret.example/a', authorize: false);
        $this->assertSame(0, LinkPreview::query()->count());

        ChatterSettings::$resolveHostIps = fn (): array => ['8.8.8.8'];
        Http::fake([
            '*' => Http::response('<html><title>Hello</title></html>'),
        ]);
        $order->chatter()->post('See https://public.example/a', authorize: false);

        $this->assertDatabaseHas('chatter_link_previews', [
            'title' => 'Hello',
            'status' => 'ready',
        ]);
    }

    public function test_a_blacklisted_address_is_not_emailed(): void
    {
        Mail::fake();

        Blacklist::query()->create([
            'email' => 'blocked@example.com',
            'reason' => 'Bounced',
        ]);
        $contact = Contact::query()->create([
            'name' => 'Blocked',
            'email' => 'blocked@example.com',
        ]);
        $order = Order::query()->create(['reference' => 'SO-10', 'status' => 'draft']);

        $order->chatter()->post('Hello', recipients: [$contact], authorize: false);

        $this->assertDatabaseHas('chatter_notifications', [
            'recipient_id' => $contact->id,
            'status' => 'failed',
            'channel' => 'mail',
        ]);
        Mail::assertNothingSent();
    }

    public function test_editing_a_message_does_not_notify_again(): void
    {
        Mail::fake();

        $staff = User::query()->create([
            'name' => 'Staff',
            'email' => 'staff@example.com',
            'is_internal' => true,
            'can_update' => true,
        ]);
        $contact = Contact::query()->create([
            'name' => 'Ada',
            'email' => 'ada@example.com',
        ]);
        $order = Order::query()->create(['reference' => 'SO-11', 'status' => 'draft']);

        $this->actingAs($staff);
        $message = $order->chatter()->post('Hello', recipients: [$contact]);
        $count = ChatterNotification::query()->count();

        app(ChatterService::class)->editMessage($message, 'Hello again');

        $this->assertSame($count, ChatterNotification::query()->count());
        $this->assertNotNull($message->fresh()->edited_at);
    }

    public function test_the_record_panel_renders_the_thread(): void
    {
        $staff = User::query()->create([
            'name' => 'Staff',
            'email' => 'staff@example.com',
            'is_internal' => true,
            'can_view' => true,
            'can_update' => true,
        ]);
        $order = Order::query()->create(['reference' => 'SO-13', 'status' => 'draft']);
        $order->chatter()->post('Shipped today', authorize: false);

        $this->actingAs($staff);

        Livewire::test(ChatterPanel::class, [
            'subjectType' => $order->getMorphClass(),
            'subjectId' => $order->getKey(),
            'portal' => false,
        ])
            ->assertSee('Shipped today')
            ->assertSee('Send message')
            ->assertSee('Log note');
    }

    public function test_tracking_can_be_paused(): void
    {
        $order = Order::query()->create(['reference' => 'SO-12', 'status' => 'draft']);

        Order::withoutChatterTracking(function () use ($order): void {
            $order->update(['reference' => 'SO-12B']);
        });

        $this->assertSame(0, Message::query()->where('kind', 'system')->count());
    }
}
