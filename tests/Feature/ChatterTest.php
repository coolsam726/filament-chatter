<?php

declare(strict_types=1);

namespace Coolsam\Chatter\Tests\Feature;

use Coolsam\Chatter\Chatter\Chatter;
use Coolsam\Chatter\Chatter\ChatterRegistry;
use Coolsam\Chatter\Chatter\ChatterSettings;
use Coolsam\Chatter\Livewire\ChatterPanel;
use Coolsam\Chatter\Mail\ChatterMessageMail;
use Coolsam\Chatter\Models\Activity;
use Coolsam\Chatter\Models\Attachment;
use Coolsam\Chatter\Models\Blacklist;
use Coolsam\Chatter\Models\ChatterNotification;
use Coolsam\Chatter\Models\LinkPreview;
use Coolsam\Chatter\Models\Message;
use Coolsam\Chatter\Models\Reaction;
use Coolsam\Chatter\Services\ChatterService;
use Coolsam\Chatter\Tests\Models\Contact;
use Coolsam\Chatter\Tests\Models\Order;
use Coolsam\Chatter\Tests\Models\OrderItem;
use Coolsam\Chatter\Tests\Models\Project;
use Coolsam\Chatter\Tests\Models\Ticket;
use Coolsam\Chatter\Tests\Models\User;
use Coolsam\Chatter\Tests\TestCase;
use Illuminate\Http\UploadedFile;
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

    public function test_done_activity_timeline_shows_original_note_when_present(): void
    {
        $staff = User::query()->create([
            'name' => 'Staff',
            'email' => 'staff-activity-note@example.com',
            'is_internal' => true,
            'can_view' => true,
            'can_update' => true,
        ]);
        $order = Order::query()->create(['reference' => 'SO-5B', 'status' => 'draft']);

        $withNote = $order->chatter()->scheduleActivity(
            'todo',
            due: now()->addDay(),
            summary: 'To-Do',
            note: 'We want to start doing this. We are setting a todo',
        );
        $withNoteMessage = $order->chatter()->completeActivity($withNote);

        $withoutNote = $order->chatter()->scheduleActivity(
            'meeting',
            due: now()->addDay(),
            summary: 'Meeting',
        );
        $withoutNoteMessage = $order->chatter()->completeActivity($withoutNote);

        $this->actingAs($staff);

        $html = Livewire::test(ChatterPanel::class, [
            'subjectType' => $order->getMorphClass(),
            'subjectId' => $order->getKey(),
            'portal' => false,
        ])->html();

        $withNoteItem = $this->threadItemMarkup($html, $withNoteMessage->id);
        $withoutNoteItem = $this->threadItemMarkup($html, $withoutNoteMessage->id);

        $this->assertStringContainsString('fc-event-original-note', $withNoteItem);
        $this->assertStringContainsString('Original note:', $withNoteItem);
        $this->assertStringContainsString('We want to start doing this. We are setting a todo', $withNoteItem);
        $this->assertStringContainsString('fc-state is-done', $withNoteItem);

        $this->assertStringNotContainsString('fc-event-original-note', $withoutNoteItem);
        $this->assertStringNotContainsString('Original note:', $withoutNoteItem);

        $withNoteMessage->load('activity.type');
        $event = $withNoteMessage->activityEvent();
        $this->assertNotNull($event);
        $this->assertTrue($event['showNote']);
        $this->assertSame('We want to start doing this. We are setting a todo', $event['note']);
        $this->assertNotNull($event['noteHtml']);

        $withoutNoteMessage->load('activity.type');
        $emptyEvent = $withoutNoteMessage->activityEvent();
        $this->assertNotNull($emptyEvent);
        $this->assertFalse($emptyEvent['showNote']);
        $this->assertNull($emptyEvent['note']);
        $this->assertNull($emptyEvent['noteHtml']);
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

    public function test_attachment_preview_follows_the_record_view_ability(): void
    {
        Storage::fake('local');

        $order = Order::query()->create(['reference' => 'SO-15', 'status' => 'draft']);
        $image = $order->chatter()->attach([
            'name' => 'photo.png',
            'mime' => 'image/png',
            'contents' => 'png-bytes',
        ]);
        $note = $order->chatter()->attach([
            'name' => 'note.txt',
            'mime' => 'text/plain',
            'contents' => 'hello from the file',
        ]);
        $zip = $order->chatter()->attach([
            'name' => 'bundle.zip',
            'mime' => 'application/zip',
            'contents' => 'PK',
        ]);
        $missing = Attachment::query()->create([
            'uuid' => (string) str()->uuid(),
            'subject_type' => $order->getMorphClass(),
            'subject_id' => $order->getKey(),
            'disk' => 'local',
            'path' => 'chatter/missing/gone.txt',
            'name' => 'gone.txt',
            'mime' => 'text/plain',
            'size' => 0,
        ]);
        $viewer = User::query()->create([
            'name' => 'Viewer',
            'email' => 'viewer-preview@example.com',
            'can_view' => true,
        ]);
        $blocked = User::query()->create([
            'name' => 'Blocked',
            'email' => 'blocked-preview@example.com',
            'can_view' => false,
        ]);

        $this->assertFalse($missing->isPreviewable());

        $imageResponse = $this->actingAs($viewer)
            ->get(route('chatter.attachments.preview', $image));
        $imageResponse->assertOk();
        $this->assertStringContainsString('inline', (string) $imageResponse->headers->get('Content-Disposition'));

        $text = $this->actingAs($viewer)
            ->get(route('chatter.attachments.preview', $note));
        $text->assertOk();
        $this->assertStringContainsString('hello from the file', $text->streamedContent());
        $this->assertStringContainsString('inline', (string) $text->headers->get('Content-Disposition'));

        $this->actingAs($viewer)
            ->get(route('chatter.attachments.preview', $zip))
            ->assertNotFound();

        $this->actingAs($viewer)
            ->get(route('chatter.attachments.preview', $missing))
            ->assertNotFound();

        $this->actingAs($blocked)
            ->get(route('chatter.attachments.preview', $image))
            ->assertForbidden();

        $this->actingAs($blocked)
            ->get(route('chatter.attachments.preview', $note))
            ->assertForbidden();
    }

    public function test_file_cards_show_thumbnails_and_open_preview(): void
    {
        Storage::fake('local');

        $staff = User::query()->create([
            'name' => 'Staff',
            'email' => 'staff-files@example.com',
            'is_internal' => true,
            'can_view' => true,
            'can_update' => true,
        ]);
        $order = Order::query()->create(['reference' => 'SO-16', 'status' => 'draft']);
        $message = $order->chatter()->post('See the photo', authorize: false, attachments: [[
            'name' => 'photo.png',
            'mime' => 'image/png',
            'contents' => base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg=='),
        ]]);
        $image = $message->attachments()->first();
        $this->assertInstanceOf(Attachment::class, $image);
        $pdf = $order->chatter()->attach([
            'name' => 'sheet.pdf',
            'mime' => 'application/pdf',
            'contents' => "%PDF-1.4\n",
        ]);
        $zip = $order->chatter()->attach([
            'name' => 'bundle.zip',
            'mime' => 'application/zip',
            'contents' => 'PK',
        ]);

        $this->actingAs($staff);

        $panel = Livewire::test(ChatterPanel::class, [
            'subjectType' => $order->getMorphClass(),
            'subjectId' => $order->getKey(),
            'portal' => false,
        ]);

        $imagePreviewUrl = route('chatter.attachments.preview', $image);
        $pdfPreviewUrl = route('chatter.attachments.preview', $pdf);
        $html = $panel->html();

        $this->assertMatchesRegularExpression(
            '/<img\b(?=[^>]*\bclass="fc-file-thumb")(?=[^>]*\bsrc="'.preg_quote($imagePreviewUrl, '/').'")[^>]*>/s',
            $html,
        );
        $this->assertStringContainsString('wire:click="openPreview('.$image->id.')"', $html);
        $this->assertStringNotContainsString('fc-file-preview', $html);

        $messageHtml = $this->threadItemMarkup($html, $message->id);
        $this->assertStringContainsString($imagePreviewUrl, $messageHtml);
        $this->assertStringContainsString('fc-file-thumb', $messageHtml);
        $this->assertStringContainsString('wire:click="openPreview('.$image->id.')"', $messageHtml);

        $panel->call('openPreview', $pdf->id)
            ->assertSet('previewId', $pdf->id);

        $previewHtml = $panel->html();
        $this->assertStringContainsString('fc-file-preview', $previewHtml);
        $this->assertMatchesRegularExpression(
            '/<iframe\b(?=[^>]*\bclass="fc-file-preview-frame")(?=[^>]*\bsrc="'.preg_quote($pdfPreviewUrl, '/').'[^"]*")[^>]*>/s',
            $previewHtml,
        );
        $this->assertStringContainsString(route('chatter.attachments.download', $pdf), $previewHtml);

        $panel->call('openPreview', $image->id)
            ->assertSet('previewId', $image->id);
        $imagePreviewHtml = $panel->html();
        $this->assertMatchesRegularExpression(
            '/<img\b(?=[^>]*\bclass="fc-file-preview-image")(?=[^>]*\bsrc="'.preg_quote($imagePreviewUrl, '/').'")[^>]*>/s',
            $imagePreviewHtml,
        );

        $panel->call('closePreview')
            ->assertSet('previewId', null);

        $panel->assertActionNotMounted('files')
            ->mountAction('files')
            ->assertActionMounted('files');

        // Action modals use a Livewire partial after mountAction(); assert the
        // mounted schema HTML instead of the panel shell.
        $schema = (new \ReflectionMethod($panel->instance(), 'getMountedActionSchema'))
            ->invoke($panel->instance());
        $this->assertNotNull($schema);
        $modalHtml = $schema->toHtml();
        $this->assertStringContainsString('fc-files-action', $modalHtml);
        $this->assertStringContainsString('wire:click="openPreview('.$pdf->id.')"', $modalHtml);
        $this->assertStringContainsString('fc-file-badge is-pdf', $modalHtml);
        $this->assertStringContainsString(route('chatter.attachments.download', $zip), $modalHtml);
        $this->assertMatchesRegularExpression(
            '/<iframe\b(?=[^>]*\bclass="fc-file-pdf-frame")(?=[^>]*\bsrc="'.preg_quote($pdfPreviewUrl, '/').'[^"]*")[^>]*>/s',
            $modalHtml,
        );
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
            ->assertSee('External')
            ->assertSee('Note')
            ->assertSee('Activity');
    }

    public function test_tracking_can_be_paused(): void
    {
        $order = Order::query()->create(['reference' => 'SO-12', 'status' => 'draft']);

        Order::withoutChatterTracking(function () use ($order): void {
            $order->update(['reference' => 'SO-12B']);
        });

        $this->assertSame(0, Message::query()->where('kind', 'system')->count());
    }

    public function test_related_item_create_update_delete_posts_on_parent_timeline(): void
    {
        $order = Order::query()->create(['reference' => 'SO-rel', 'status' => 'draft']);

        $item = OrderItem::query()->create([
            'order_id' => $order->getKey(),
            'name' => 'Widgets',
            'quantity' => 2,
            'unit_price' => 10.50,
        ]);

        $added = Message::query()
            ->where('kind', 'system')
            ->where('subject_type', $order->getMorphClass())
            ->where('subject_id', $order->getKey())
            ->latest('id')
            ->first();

        $this->assertInstanceOf(Message::class, $added);
        $this->assertStringContainsString('Order item added: Widgets', strip_tags((string) $added->body));
        $this->assertCount(3, $added->trackingValues);
        $this->assertSame('Widgets', $added->trackingValues->firstWhere('field', 'name')?->new_display);
        $this->assertSame('2', $added->trackingValues->firstWhere('field', 'quantity')?->new_display);

        $item->update(['quantity' => 5, 'unit_price' => 12.00]);

        $updated = Message::query()
            ->where('kind', 'system')
            ->where('subject_type', $order->getMorphClass())
            ->where('subject_id', $order->getKey())
            ->latest('id')
            ->first();

        $this->assertInstanceOf(Message::class, $updated);
        $this->assertNotSame($added->id, $updated->id);
        $this->assertStringContainsString('Order item updated: Widgets', strip_tags((string) $updated->body));
        $this->assertCount(2, $updated->trackingValues);
        $quantity = $updated->trackingValues->firstWhere('field', 'quantity');
        $this->assertSame('2', $quantity?->old_display);
        $this->assertSame('5', $quantity?->new_display);

        $item->delete();

        $deleted = Message::query()
            ->where('kind', 'system')
            ->where('subject_type', $order->getMorphClass())
            ->where('subject_id', $order->getKey())
            ->latest('id')
            ->first();

        $this->assertInstanceOf(Message::class, $deleted);
        $this->assertNotSame($updated->id, $deleted->id);
        $this->assertStringContainsString('Order item deleted: Widgets', strip_tags((string) $deleted->body));
        $this->assertCount(3, $deleted->trackingValues);
        $this->assertSame('Widgets', $deleted->trackingValues->firstWhere('field', 'name')?->old_display);
        $this->assertNull($deleted->trackingValues->firstWhere('field', 'name')?->new_display);

        // Related rows are never written onto the child subject.
        $this->assertSame(0, Message::query()
            ->where('subject_type', $item->getMorphClass())
            ->count());
    }

    public function test_related_tracking_respects_without_chatter_tracking(): void
    {
        $order = Order::query()->create(['reference' => 'SO-rel-pause', 'status' => 'draft']);

        Order::withoutChatterTracking(function () use ($order): void {
            OrderItem::query()->create([
                'order_id' => $order->getKey(),
                'name' => 'Silent',
                'quantity' => 1,
            ]);
        });

        $this->assertSame(0, Message::query()->where('kind', 'system')->count());
    }

    public function test_filament_actions_open_and_a_like_is_one_reaction(): void
    {
        $staff = User::query()->create([
            'name' => 'Staff',
            'email' => 'staff-tabs@example.com',
            'is_internal' => true,
            'can_view' => true,
            'can_update' => true,
        ]);
        $order = Order::query()->create(['reference' => 'SO-14', 'status' => 'draft']);
        $message = $order->chatter()->post('Ship the crate', authorize: false);
        $body = (string) $message->body;

        $this->actingAs($staff);

        $panel = Livewire::test(ChatterPanel::class, [
            'subjectType' => $order->getMorphClass(),
            'subjectId' => $order->getKey(),
            'portal' => false,
        ]);

        $panel->assertSee('Ship the crate')
            ->assertActionNotMounted('files')
            ->assertActionExists('external')
            ->assertActionExists('internal')
            ->assertActionExists('note')
            ->assertActionExists('activity')
            ->assertActionExists('search')
            ->assertActionExists('followers')
            ->assertActionExists('files')
            ->assertActionDoesNotExist('addReaction');
        $this->assertStringNotContainsString('fc-files-action', $panel->html());
        $this->assertStringNotContainsString('fc-composer', $panel->html());
        $this->assertStringNotContainsString('fc-activity-dialog', $panel->html());

        $panel->mountAction('files')
            ->assertActionMounted('files');

        $panel->unmountAction()
            ->mountAction('external')
            ->assertActionMounted('external')
            ->assertSee('Ship the crate');
        $this->assertStringContainsString('id="message-'.$message->id.'"', $panel->html());
        $this->assertStringNotContainsString('fc-composer', $panel->html());

        $panel->unmountAction()
            ->mountAction('activity')
            ->assertActionMounted('activity')
            ->assertSee('Ship the crate');
        $this->assertStringNotContainsString('fc-composer', $panel->html());

        $panel->unmountAction()
            ->mountAction('followers')
            ->assertActionMounted('followers')
            ->assertSee('Ship the crate');

        $panel->unmountAction()
            ->mountAction('search')
            ->assertActionMounted('search')
            ->assertSee('Ship the crate');

        $panel->unmountAction();

        $reactActions = $this->messageActionsMarkup($panel->html(), $message->id);
        $this->assertStringContainsString('fc-emoji-picker', $reactActions);
        $this->assertStringContainsString('emoji-picker-button', $reactActions);
        $this->assertStringContainsString('emoji-picker-popup', $reactActions);
        $this->assertStringContainsString('emoji-picker-toggle', $reactActions);
        $this->assertStringNotContainsString('mountAction(\'addReaction\'', $reactActions);
        $this->assertStringNotContainsString('Pick an emoji', $panel->html());

        $panel->call('toggleReaction', $message->id, 'like');

        $this->assertSame($body, (string) $message->fresh()->body);
        $this->assertStringNotContainsString('👍', (string) $message->fresh()->body);
        $this->assertSame(1, Reaction::query()->where('message_id', $message->id)->count());
        $this->assertSame('👍', Reaction::query()->where('message_id', $message->id)->value('emoji'));

        $html = $panel->html();
        $actions = $this->messageActionsMarkup($html, $message->id);
        $this->assertStringContainsString('aria-label="React"', $actions);
        $this->assertStringContainsString('data-fc-icon="heroicon-o-face-smile"', $actions);
        $this->assertSame(0, substr_count($actions, '👍'), $actions);
        $this->assertStringContainsString('👍 1', strip_tags($this->threadItemMarkup($html, $message->id)));
        $this->assertStringContainsString('fc-msg-reactions', $html);

        $panel->call('toggleReaction', $message->id, 'like');

        $this->assertSame(0, Reaction::query()->where('message_id', $message->id)->count());
        $this->assertSame($body, (string) $message->fresh()->body);
        $afterHtml = $panel->html();
        $after = $this->messageActionsMarkup($afterHtml, $message->id);
        $this->assertStringContainsString('aria-label="React"', $after);
        $this->assertStringContainsString('data-fc-icon="heroicon-o-face-smile"', $after);
        $this->assertSame(0, substr_count($after, '👍'), $after);
        $this->assertStringNotContainsString('👍 1', strip_tags($this->threadItemMarkup($afterHtml, $message->id)));
        $this->assertStringNotContainsString('fc-msg-reactions', $this->threadItemMarkup($afterHtml, $message->id));
    }

    public function test_all_timeline_rows_share_react_star_copy_link_actions(): void
    {
        $staff = User::query()->create([
            'name' => 'Staff',
            'email' => 'staff-history@example.com',
            'is_internal' => true,
            'can_view' => true,
            'can_update' => true,
        ]);
        $order = Order::query()->create(['reference' => 'SO-20', 'status' => 'draft']);
        $comment = $order->chatter()->post('Shipped the crate', authorize: false);
        $note = $order->chatter()->note('Private context');

        $paragraph = rtrim(str_repeat('Voluptates unde nihil aliquam. ', 7));
        $order->update([
            'reference' => $paragraph,
            'status' => 'confirmed',
        ]);

        $tracked = Message::query()->where('kind', 'system')->whereHas('trackingValues')->first();
        $this->assertInstanceOf(Message::class, $tracked);

        $oldDump = rtrim(str_repeat('Old paragraph sentence. ', 6));
        $newDump = rtrim(str_repeat('New paragraph sentence. ', 6));
        $dumped = $order->chatter()->post(
            "Description: {$oldDump} → {$newDump}",
            kind: 'system',
            authorize: false,
        );
        $this->assertInstanceOf(Message::class, $dumped);

        $todo = $order->chatter()->scheduleActivity('todo', due: now()->addDay());
        $todoMessage = $order->chatter()->completeActivity($todo);
        $call = $order->chatter()->scheduleActivity('call', due: now()->addDay(), summary: 'Call the customer');
        $callMessage = $order->chatter()->completeActivity($call, 'Reached them');

        $this->actingAs($staff);

        $html = Livewire::test(ChatterPanel::class, [
            'subjectType' => $order->getMorphClass(),
            'subjectId' => $order->getKey(),
            'portal' => false,
        ])->html();

        $commentItem = $this->threadItemMarkup($html, $comment->id);
        $noteItem = $this->threadItemMarkup($html, $note->id);
        $trackedItem = $this->threadItemMarkup($html, $tracked->id);
        $dumpedItem = $this->threadItemMarkup($html, $dumped->id);
        $todoItem = $this->threadItemMarkup($html, $todoMessage->id);
        $callItem = $this->threadItemMarkup($html, $callMessage->id);

        foreach ([$comment->id, $note->id, $tracked->id, $dumped->id, $todoMessage->id, $callMessage->id] as $messageId) {
            $item = $this->threadItemMarkup($html, $messageId);
            $actions = $this->messageActionsMarkup($html, $messageId);
            $this->assertStringContainsString('fc-msg-actions', $item);
            $this->assertStringContainsString('aria-label="React"', $actions);
            $this->assertStringContainsString('aria-label="Star"', $actions);
            $this->assertStringContainsString('aria-label="Copy link"', $actions);
            $this->assertStringContainsString('data-fc-icon="heroicon-o-face-smile"', $actions);
            $this->assertStringContainsString('data-fc-icon="heroicon-o-star"', $actions);
            $this->assertStringContainsString('data-fc-icon="heroicon-o-link"', $actions);
            $this->assertStringContainsString('fc-emoji-picker', $actions);
            $this->assertStringContainsString('emoji-picker-button', $actions);
            $this->assertStringNotContainsString('mountAction(\'addReaction\'', $actions);
            $this->assertSame(0, substr_count($actions, '👍'), $actions);
            $this->assertStringNotContainsString('aria-label="Like"', $actions);
            $this->assertStringNotContainsString('aria-label="Reply"', $actions);
            $this->assertStringNotContainsString('aria-label="Forward"', $actions);
            $this->assertStringNotContainsString('aria-label="Edit"', $actions);
            $this->assertStringNotContainsString('aria-label="Delete"', $actions);
            $this->assertStringNotContainsString('aria-label="Pin"', $actions);
            $this->assertStringNotContainsString('aria-label="Translate"', $actions);
        }

        foreach ([$trackedItem, $dumpedItem, $todoItem, $callItem] as $item) {
            $this->assertStringContainsString('fc-event', $item);
        }

        $reference = $tracked->trackingValues->firstWhere('field', 'reference');
        $this->assertNotNull($reference);
        $this->assertGreaterThan(72, mb_strlen((string) $reference->new_display));
        $this->assertStringContainsString('Updated Reference, Status', $trackedItem);
        $this->assertMatchesRegularExpression('/fc-change-field">\s*Reference\s*</', $trackedItem);
        $this->assertStringContainsString('class="fc-change is-long"', $trackedItem);
        $this->assertStringContainsString('title="'.e((string) $reference->new_display).'"', $trackedItem);
        $this->assertStringContainsString('class="fc-change is-short"', $trackedItem);

        $this->assertSame(1, preg_match('/<li class="fc-change is-long">.*?<\/li>/s', $trackedItem, $longChange));
        $this->assertStringNotContainsString('→', $longChange[0]);
        $this->assertSame(1, preg_match('/<li class="fc-change is-short">.*?<\/li>/s', $trackedItem, $shortChange));
        $this->assertStringContainsString('→', $shortChange[0]);
        $this->assertStringContainsString('draft', $shortChange[0]);
        $this->assertStringContainsString('confirmed', $shortChange[0]);

        $this->assertStringContainsString('Updated Description', $dumpedItem);
        $this->assertMatchesRegularExpression('/fc-change-field">\s*Description\s*</', $dumpedItem);
        $this->assertStringNotContainsString('→', $dumpedItem);
        $this->assertStringContainsString($oldDump, $dumpedItem);
        $this->assertStringContainsString($newDump, $dumpedItem);

        $this->assertSame(2, substr_count(strip_tags((string) $todoMessage->body), 'To-do'));
        $this->assertSame(1, substr_count($todoItem, 'To-do'), $todoItem);
        $this->assertStringContainsString('fc-state is-done', $todoItem);
        $this->assertStringContainsString('>Done<', $todoItem);

        $this->assertStringContainsString('fc-event-verb">Call<', $callItem);
        $this->assertStringContainsString('Call the customer', $callItem);
        $this->assertStringContainsString('Reached them', $callItem);
        $this->assertSame(1, substr_count($callItem, '>Call<'), $callItem);
    }

    public function test_the_thread_loads_the_latest_page_then_older_messages(): void
    {
        $staff = User::query()->create([
            'name' => 'Staff',
            'email' => 'staff-pages@example.com',
            'is_internal' => true,
            'can_view' => true,
            'can_update' => true,
        ]);
        $order = Order::query()->create(['reference' => 'SO-40', 'status' => 'draft']);

        $this->actingAs($staff);

        $order->chatter()->post('Oldest note', kind: 'note', authorize: false);

        foreach (range(1, 24) as $number) {
            $order->chatter()->post(sprintf('Timeline row %02d', $number), authorize: false);
        }

        $panel = Livewire::test(ChatterPanel::class, [
            'subjectType' => $order->getMorphClass(),
            'subjectId' => $order->getKey(),
            'portal' => false,
        ]);

        $html = $panel->html();

        $this->assertSame(20, substr_count($html, 'id="message-'));
        $this->assertStringContainsString('Timeline row 24', $html);
        $this->assertStringContainsString('Timeline row 05', $html);
        $this->assertStringNotContainsString('Timeline row 04', $html);
        $this->assertStringNotContainsString('Oldest note', $html);
        $panel->assertSee('External');
        $this->assertStringContainsString('Older messages', $html);

        $panel->call('loadOlder');
        $html = $panel->html();

        $this->assertSame(25, substr_count($html, 'id="message-'));
        $this->assertStringContainsString('Timeline row 04', $html);
        $this->assertStringContainsString('Timeline row 01', $html);
        $this->assertStringContainsString('Oldest note', $html);
        $this->assertStringContainsString('Timeline row 24', $html);
        $this->assertStringNotContainsString('Older messages', $html);
    }

    public function test_a_search_hit_outside_the_first_page_is_rendered_and_highlighted(): void
    {
        $staff = User::query()->create([
            'name' => 'Staff',
            'email' => 'staff-jump@example.com',
            'is_internal' => true,
            'can_view' => true,
            'can_update' => true,
        ]);
        $order = Order::query()->create(['reference' => 'SO-41', 'status' => 'draft']);

        $this->actingAs($staff);

        $oldest = $order->chatter()->post('M-001 buried in the thread', authorize: false);

        foreach (range(2, 40) as $number) {
            $order->chatter()->post(sprintf('M-%03d later note', $number), authorize: false);
        }

        $panel = Livewire::test(ChatterPanel::class, [
            'subjectType' => $order->getMorphClass(),
            'subjectId' => $order->getKey(),
            'portal' => false,
        ]);

        $before = $panel->html();
        $this->assertStringNotContainsString('id="message-'.$oldest->id.'"', $before);

        $panel->assertActionExists('search');
        $panel->call('focusMessage', $oldest->id);

        $html = $panel->html();
        $item = $this->threadItemMarkup($html, $oldest->id);

        $this->assertStringContainsString('M-001 buried in the thread', $item);
        $this->assertStringContainsString('is-jump', $item);
        $this->assertStringContainsString('M-011 later note', $html);
        $this->assertStringContainsString('M-040 later note', $html);
        $this->assertStringNotContainsString('M-012 later note', $html);
        $this->assertSame(31, substr_count($html, 'id="message-'));
    }

    public function test_composer_modes_notes_activities_and_the_timeline(): void
    {
        Mail::fake();
        Storage::fake('local');

        $staff = User::query()->create([
            'name' => 'Amina Staff',
            'email' => 'amina-composer@example.com',
            'is_internal' => true,
            'can_view' => true,
            'can_update' => true,
        ]);
        $contact = Contact::query()->create([
            'name' => 'Nex Test',
            'email' => 'nex-composer@example.com',
        ]);
        $order = Order::query()->create(['reference' => 'SO-90', 'status' => 'draft']);
        $order->chatter()->subscribe($contact, ['discussions']);
        $order->update(['status' => 'confirmed']);

        $tracked = Message::query()->where('kind', 'system')->first();
        $this->assertInstanceOf(Message::class, $tracked);

        $this->actingAs($staff);

        $panel = Livewire::test(ChatterPanel::class, [
            'subjectType' => $order->getMorphClass(),
            'subjectId' => $order->getKey(),
            'portal' => false,
        ]);

        $html = $panel->html();
        $this->assertStringContainsString('class="fc-date"', $html);
        $this->assertStringContainsString($tracked->created_at->format('M j, Y'), $html);
        $this->assertMatchesRegularExpression('/<ul class="fc-changes">.*<li class="fc-change is-short">.*fc-change-field">\s*Status\s*<.*→/s', $html);
        $this->assertStringNotContainsString('fc-composer', $html);

        $panel->assertActionNotMounted('files')
            ->assertActionExists('external')
            ->assertActionExists('internal')
            ->assertActionExists('note')
            ->assertActionExists('activity');

        $panel->callAction('note', data: [
            'body' => '<p>Warehouse only</p>',
            'attachments' => [],
        ]);

        $note = Message::query()->where('kind', 'note')->first();
        $this->assertInstanceOf(Message::class, $note);
        $this->assertStringContainsString('Warehouse only', (string) $note->body);
        $this->assertSame('note', $note->kind);

        $panel->callAction('internal', data: [
            'body' => '<p>Staff only</p>',
            'attachments' => [],
        ]);

        $internal = Message::query()->where('body', 'like', '%Staff only%')->first();
        $this->assertInstanceOf(Message::class, $internal);
        $this->assertSame('comment', $internal->kind);
        $this->assertTrue((bool) $internal->subtype?->internal);
        Mail::assertNothingSent();

        $panel->callAction('external', data: [
            'body' => '<p>Hello vendor</p>',
            'recipients' => [$contact->getMorphClass().'|'.$contact->getKey()],
            'attachments' => [],
        ]);

        $external = Message::query()->where('body', 'like', '%Hello vendor%')->first();
        $this->assertInstanceOf(Message::class, $external);
        $this->assertSame('comment', $external->kind);
        $this->assertFalse((bool) $external->subtype?->internal);
        $this->assertNotEmpty($external->to_recipients);
        Mail::assertSent(ChatterMessageMail::class, function (ChatterMessageMail $mail) use ($contact): bool {
            return $mail->hasTo($contact->email);
        });

        $externalItem = $this->threadItemMarkup($panel->html(), $external->id);
        $this->assertStringContainsString('fc-mail-card', $externalItem);
        $internalItem = $this->threadItemMarkup($panel->html(), $internal->id);
        $this->assertStringNotContainsString('fc-mail-card', $internalItem);

        $panel->unmountAction()
            ->callAction('activity', data: [
                'type' => 'todo',
                'summary' => 'Check the dock',
                'due' => null,
                'assignee' => $staff->getMorphClass().'|'.$staff->getKey(),
                'note' => '',
            ]);

        $activity = Activity::query()->where('summary', 'Check the dock')->first();
        $this->assertInstanceOf(Activity::class, $activity);
        $this->assertSame($staff->getKey(), $activity->assignee_id);
        $this->assertSame($staff->getMorphClass(), $activity->assignee_type);
        $this->assertSame('open', $activity->status);

        $panel->mountAction('activity')
            ->fillForm([
                'type' => 'todo',
                'summary' => 'Close the loop',
                'due' => null,
                'assignee' => $staff->getMorphClass().'|'.$staff->getKey(),
                'note' => '',
            ])
            ->callMountedAction(['complete' => true]);

        $done = Activity::query()->where('summary', 'Close the loop')->first();
        $this->assertInstanceOf(Activity::class, $done);
        $this->assertSame('done', $done->status);
        $this->assertNotNull($done->completed_at);
        $this->assertSame($staff->getKey(), $done->assignee_id);

        $count = Activity::query()->count();
        $panel->mountAction('activity')
            ->unmountAction();

        $this->assertSame($count, Activity::query()->count());
        $this->assertStringNotContainsString('fc-activity-dialog', $panel->html());
    }

    public function test_external_and_internal_actions_render_in_the_panel(): void
    {
        $staff = User::query()->create([
            'name' => 'Amina Staff',
            'email' => 'amina-modes@example.com',
            'is_internal' => true,
            'can_view' => true,
            'can_update' => true,
        ]);
        $contact = Contact::query()->create([
            'name' => 'Nex Test',
            'email' => 'nex-modes@example.com',
        ]);
        $ticket = Ticket::query()->create(['name' => 'T-composer']);
        $ticket->chatter()->subscribe($contact, ['discussions']);

        $this->actingAs($staff);

        $panel = Livewire::test(ChatterPanel::class, [
            'subjectType' => $ticket->getMorphClass(),
            'subjectId' => $ticket->getKey(),
            'portal' => false,
        ]);

        $panel->assertSee('External')
            ->assertSee('Internal')
            ->assertSee('Note')
            ->assertSee('Activity');
        $this->assertStringNotContainsString('fc-composer', $panel->html());
        $panel->assertActionExists('external')
            ->assertActionExists('internal')
            ->assertActionExists('note')
            ->assertActionExists('activity')
            ->assertActionExists('search')
            ->assertActionExists('followers')
            ->assertActionExists('files');

        $panel->mountAction('external')->assertActionMounted('external');
        $panel->unmountAction()->mountAction('internal')->assertActionMounted('internal');
        $panel->unmountAction()->mountAction('note')->assertActionMounted('note');
        $panel->unmountAction()->mountAction('activity')->assertActionMounted('activity');
        $this->assertStringNotContainsString('fc-composer', $panel->html());

        $blocked = User::query()->create([
            'name' => 'Viewer',
            'email' => 'viewer-modes@example.com',
            'is_internal' => true,
            'can_view' => true,
            'can_update' => false,
        ]);
        $order = Order::query()->create(['reference' => 'SO-modes', 'status' => 'draft']);

        $this->actingAs($blocked);

        $denied = Livewire::test(ChatterPanel::class, [
            'subjectType' => $order->getMorphClass(),
            'subjectId' => $order->getKey(),
            'portal' => false,
        ]);

        $denied->assertActionNotMounted('files')
            ->assertActionHidden('external')
            ->assertActionHidden('internal')
            ->assertActionHidden('note');
        $this->assertStringNotContainsString('fc-composer', $denied->html());
    }

    public function test_external_action_stores_an_uploaded_attachment(): void
    {
        Storage::fake('local');

        $staff = User::query()->create([
            'name' => 'Staff',
            'email' => 'staff-upload-action@example.com',
            'is_internal' => true,
            'can_view' => true,
            'can_update' => true,
        ]);
        $order = Order::query()->create(['reference' => 'SO-upload', 'status' => 'draft']);

        $this->actingAs($staff);

        $file = UploadedFile::fake()->create('packing-list.pdf', 12, 'application/pdf');

        Livewire::test(ChatterPanel::class, [
            'subjectType' => $order->getMorphClass(),
            'subjectId' => $order->getKey(),
            'portal' => false,
        ])->assertActionNotMounted('files')
            ->callAction('external', data: [
                'body' => '<p>Packing list attached</p>',
                'recipients' => [],
                'attachments' => [$file],
            ]);

        $message = Message::query()->where('body', 'like', '%Packing list attached%')->first();
        $this->assertInstanceOf(Message::class, $message);
        $this->assertSame(1, $message->attachments()->count());
        $this->assertSame('packing-list.pdf', $message->attachments()->first()?->name);
    }

    private function threadItemMarkup(string $html, int $messageId): string
    {
        $needle = 'id="message-'.$messageId.'"';
        $start = strpos($html, $needle);
        $this->assertNotFalse($start, 'Message markup missing for '.$messageId);

        $open = strrpos(substr($html, 0, $start), '<li');
        $this->assertNotFalse($open);

        $next = strpos($html, 'id="message-', $start + strlen($needle));
        $end = $next === false
            ? strpos($html, '</ol>', $start)
            : strrpos(substr($html, 0, $next), '<li');
        $this->assertNotFalse($end);
        $this->assertGreaterThan($open, $end);

        return substr($html, $open, $end - $open);
    }

    private function assertOnlyActiveTab(string $html, string $label): void
    {
        preg_match_all('/<button\b[^>]*\bis-active\b[^>]*>(.*?)<\/button>/s', $html, $matches);

        $labels = array_map(
            fn (string $inner): string => trim(html_entity_decode(strip_tags($inner))),
            $matches[1],
        );

        $this->assertSame([$label], $labels, 'Active tabs: '.implode(' | ', $labels));
    }

    private function messageActionsMarkup(string $html, int $messageId): string
    {
        $item = $this->threadItemMarkup($html, $messageId);
        $this->assertSame(
            1,
            preg_match('/<div\b[^>]*\bclass="[^"]*\bfc-msg-actions\b[^"]*"[^>]*>(.*)<\/div>\s*<\/header>/s', $item, $actions),
            'Message actions missing',
        );

        return $actions[1];
    }
}
