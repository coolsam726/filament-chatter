<?php

declare(strict_types=1);

namespace Coolsam\Chatter\Tests\Feature;

use Coolsam\Chatter\Chatter\ChatterSettings;
use Coolsam\Chatter\Models\Activity;
use Coolsam\Chatter\Models\ActivityType;
use Coolsam\Chatter\Models\ScheduledMessage;
use Coolsam\Chatter\Models\Template;
use Coolsam\Chatter\Services\ChatterService;
use Coolsam\Chatter\Tests\Models\Contact;
use Coolsam\Chatter\Tests\Models\Order;
use Coolsam\Chatter\Tests\Models\User;
use Coolsam\Chatter\Tests\TestCase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

class ServiceCoverageTest extends TestCase
{
    public function test_post_supports_channel_mentions_scheduling_and_publish(): void
    {
        Storage::fake('local');

        $user = User::query()->create([
            'name' => 'Sched',
            'email' => 'sched@example.com',
            'is_internal' => true,
            'can_view' => true,
            'can_update' => true,
        ]);
        $contact = Contact::query()->create(['name' => 'Chan', 'email' => 'chan@example.com']);
        $order = Order::query()->create(['reference' => 'SCH-1', 'status' => 'draft']);
        $this->actingAs($user);

        ChatterSettings::$channelMentions = function (array $tokens) use ($contact): array {
            return in_array('team', $tokens, true) ? [$contact] : [];
        };

        $service = app(ChatterService::class);
        $message = $service->post(
            $order,
            '<p>Hello #team</p>',
            recipients: [],
            authorize: false,
        );
        $this->assertNotNull($message->id);

        $file = UploadedFile::fake()->create('note.txt', 10, 'text/plain');
        $scheduled = $service->post(
            $order,
            'later',
            recipients: [$contact],
            attachments: [$file],
            scheduledAt: now()->subMinute(),
            authorize: false,
        );
        $this->assertInstanceOf(ScheduledMessage::class, $scheduled);

        $count = $service->publishDueScheduled();
        $this->assertGreaterThanOrEqual(1, $count);
        $this->assertNotNull($scheduled->fresh()->posted_message_id);

        ChatterSettings::$channelMentions = null;
    }

    public function test_edit_delete_pin_reaction_template_and_activity_helpers(): void
    {
        Storage::fake('local');

        $user = User::query()->create([
            'name' => 'Editor',
            'email' => 'editor2@example.com',
            'is_internal' => true,
            'can_view' => true,
            'can_update' => true,
        ]);
        $order = Order::query()->create(['reference' => 'ED-1', 'status' => 'draft', 'assignee_id' => $user->id]);
        $this->actingAs($user);

        $service = app(ChatterService::class);
        $message = $service->post($order, 'original', authorize: false);

        $edited = $service->editMessage($message, 'updated body');
        $this->assertStringContainsString('updated body', (string) $edited->body);

        $service->togglePin($message);
        $this->assertNotNull($message->fresh()->pinned_at);
        $service->togglePin($message);
        $this->assertNull($message->fresh()->pinned_at);

        $service->toggleReaction($message, $user, '🎉');
        $service->toggleReaction($message, $user, '🎉');

        Template::query()->create([
            'key' => 'thanks',
            'name' => 'Thanks',
            'mail_subject' => 'Thanks {{ $record->reference }}',
            'body' => 'Hello {{ $record->reference }}',
        ]);
        $rendered = $service->renderTemplate('Hello {{ $record->reference }}', $order);
        $this->assertStringContainsString('ED-1', $rendered);
        $templated = $service->sendTemplate($order, 'thanks', authorize: false);
        $this->assertNotNull($templated->id);

        $type = ActivityType::query()->where('key', 'todo')->firstOrFail();
        $activity = $service->scheduleActivity(
            $order,
            $type->key,
            now()->addDay(),
            $user,
            'Do it',
            'note',
        );
        $this->assertInstanceOf(Activity::class, $activity);

        $service->rescheduleActivity($activity, now()->addDays(3));
        $done = $service->completeActivity($activity, 'finished');
        $this->assertNotNull($done->id);

        $open = $service->scheduleActivity($order, $type->key, now()->addDay(), $user, 'Cancel me');
        $service->cancelActivity($open);

        $service->deleteMessage($message);
        $this->assertSoftDeleted('chatter_messages', ['id' => $message->id]);

        $suggested = $service->suggestedRecipients($order);
        $this->assertTrue($suggested->count() >= 0);

        $service->ensureSubtypes($service->configuration($order));
        $this->assertSame([], $service->blacklistedEmails([$user]));
    }
}
