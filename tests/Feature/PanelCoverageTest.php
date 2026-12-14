<?php

declare(strict_types=1);

namespace Coolsam\Chatter\Tests\Feature;

use Coolsam\Chatter\Chatter\ChatterSettings;
use Coolsam\Chatter\Contracts\ChatterAssistant;
use Coolsam\Chatter\Contracts\ChatterTranslator;
use Coolsam\Chatter\Livewire\ChatterPanel;
use Coolsam\Chatter\Models\Activity;
use Coolsam\Chatter\Models\ActivityType;
use Coolsam\Chatter\Models\CannedResponse;
use Coolsam\Chatter\Models\Follower;
use Coolsam\Chatter\Models\LinkPreview;
use Coolsam\Chatter\Models\Template;
use Coolsam\Chatter\Tests\Models\Contact;
use Coolsam\Chatter\Tests\Models\Order;
use Coolsam\Chatter\Tests\Models\User;
use Coolsam\Chatter\Tests\TestCase;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Livewire\Livewire;

class FakeTranslator implements ChatterTranslator
{
    public function translate(string $html, string $locale): string
    {
        return '[translated] '.$html;
    }
}

class FakeAssistant implements ChatterAssistant
{
    public function draft(string $prompt, Model $record): string
    {
        return 'Draft for '.$prompt;
    }

    public function summarize(Model $record, iterable $messages): string
    {
        return 'Summary of '.iterator_count(is_array($messages) ? new \ArrayIterator($messages) : $messages);
    }
}

class PanelCoverageTest extends TestCase
{
    private function staff(): User
    {
        return User::query()->create([
            'name' => 'Panel Staff',
            'email' => 'panel-'.Str::random(6).'@example.com',
            'is_internal' => true,
            'can_view' => true,
            'can_update' => true,
        ]);
    }

    public function test_panel_public_methods_cover_composer_tabs_and_thread_actions(): void
    {
        ChatterSettings::$translator = FakeTranslator::class;
        ChatterSettings::$assistant = FakeAssistant::class;

        $user = $this->staff();
        $contact = Contact::query()->create(['name' => 'Cust', 'email' => 'cust@example.com']);
        $order = Order::query()->create([
            'reference' => 'PANEL-1',
            'status' => 'draft',
            'customer_id' => $contact->id,
            'assignee_id' => $user->id,
        ]);
        $this->actingAs($user);

        $message = $order->chatter()->note('seed note');
        $public = $order->chatter()->post('public message', recipients: [$contact]);
        $order->chatter()->subscribe($user);
        $follower = Follower::query()->forSubject($order)->where('actor_id', $user->id)->firstOrFail();

        $type = ActivityType::query()->where('key', 'todo')->firstOrFail();
        $activity = Activity::query()->create([
            'subject_type' => $order->getMorphClass(),
            'subject_id' => $order->getKey(),
            'activity_type_id' => $type->id,
            'summary' => 'Do work',
            'status' => 'open',
            'due_at' => now()->addDay(),
            'assignee_type' => $user->getMorphClass(),
            'assignee_id' => $user->getKey(),
            'requester_type' => $user->getMorphClass(),
            'requester_id' => $user->getKey(),
        ]);

        $template = Template::query()->create([
            'key' => 'panel-tpl',
            'name' => 'Panel template',
            'mail_subject' => 'Hello',
            'body' => '<p>Template body</p>',
        ]);
        $canned = CannedResponse::query()->create([
            'shortcut' => 'hi',
            'body' => '<p>Canned</p>',
        ]);
        $preview = LinkPreview::query()->create([
            'message_id' => $public->id,
            'url' => 'https://example.com/page',
            'title' => 'Example',
            'status' => 'ready',
        ]);

        $panel = Livewire::test(ChatterPanel::class, [
            'subjectType' => $order->getMorphClass(),
            'subjectId' => $order->getKey(),
        ]);

        $panel
            ->call('setMode', 'external')
            ->call('setMode', 'note')
            ->assertSet('mode', 'note')
            ->set('data.body', 'a note')
            ->call('send')
            ->call('setMode', 'internal')
            ->assertSet('mode', 'internal')
            ->set('data.body', 'internal body')
            ->call('send')
            ->call('setMode', 'message')
            ->call('setMode', 'bogus')
            ->call('openMode', 'message')
            ->call('openMode', 'external')
            ->call('selectTab', 'bogus')
            ->call('selectTab', 'activities')
            ->call('discardActivity')
            ->call('selectTab', 'search')
            ->call('toggleTool', 'search')
            ->call('toggleTool', 'following')
            ->call('toggleTool', 'files')
            ->call('toggleTool', 'files')
            ->call('toggleTool', 'nope')
            ->call('selectActivityType', 'missing')
            ->call('selectActivityType', 'todo')
            ->set('activitySummary', '')
            ->call('selectActivityType', 'call')
            ->call('addTo', 'not-a-ref')
            ->call('addTo', $contact->getMorphClass().'|'.$contact->id)
            ->call('addTo', $contact->getMorphClass().'|'.$contact->id)
            ->call('removeTo', 0)
            ->call('addCc', 'bad')
            ->call('addCc', $user->getMorphClass().'|'.$user->id)
            ->call('highlight', '<p>Hello world</p>', '')
            ->call('highlight', '<p>Hello world</p>', 'Hello');

        $this->assertSame('Cust', $panel->instance()->recipientName([
            'type' => $contact->getMorphClass(),
            'id' => $contact->id,
        ]));
        $this->assertSame('Recipient', $panel->instance()->recipientName(['type' => 'Nope', 'id' => 1]));
        $this->assertSame('Panel Staff', $panel->instance()->viewerName());
        $this->assertFalse($panel->instance()->messageIsExternal($message));
        $this->assertTrue($panel->instance()->messageIsExternal($public));

        $panel
            ->call('addFollower', ['type' => $contact->getMorphClass(), 'id' => $contact->id], true)
            ->assertHasNoErrors()
            ->call('removeFollower', ['type' => $contact->getMorphClass(), 'id' => $contact->id])
            ->assertHasNoErrors();

        $followerId = (int) Follower::query()->forSubject($order)->where('actor_id', $user->id)->value('id');
        $this->assertGreaterThan(0, $followerId);

        $panel
            ->call('updateSubscription', $followerId, ['discussions'])
            ->assertHasNoErrors()
            ->call('toggleSubtype', $followerId, 'discussions')
            ->assertHasNoErrors()
            ->call('toggleSubtype', $followerId, 'note')
            ->assertHasNoErrors()
            ->set('editingId', $message->id)
            ->set('editBody', 'edited body')
            ->call('saveEdit')
            ->assertHasNoErrors()
            ->call('openEditMessage', $message->id)
            ->assertActionMounted('editMessage')
            ->callMountedAction(['body' => 'edited via action'])
            ->assertHasNoErrors()
            ->call('toggleReaction', $public->id, 'like')
            ->assertHasNoErrors()
            ->call('toggleReaction', $public->id, '👍')
            ->call('togglePin', $public->id)
            ->call('togglePin', $public->id)
            ->call('copyMessageLink', $public->id)
            ->call('translate', $public->id)
            ->set('assistantPrompt', 'Write a reply')
            ->call('draftWithAssistant')
            ->call('summarize')
            ->call('applyTemplate', $template->id)
            ->call('insertCanned', $canned->id)
            ->call('hidePreview', $preview->id)
            ->call('reply', $public->id)
            ->call('forward', $public->id)
            ->call('loadOlder')
            ->call('focusMessage', $public->id)
            ->set('data.body', 'external body')
            ->call('setMode', 'message')
            ->call('addTo', $contact->getMorphClass().'|'.$contact->id)
            ->call('send')
            ->call('selectTab', 'activities')
            ->set('activityType', 'todo')
            ->set('activitySummary', 'Scheduled')
            ->set('activityDue', now()->addDays(2)->toDateTimeString())
            ->call('scheduleActivity')
            ->assertHasNoErrors()
            ->call('complete', $activity->id, 'done')
            ->call('reschedule', $activity->id, now()->addDays(3)->toDateTimeString())
            ->call('cancelActivity', $activity->id)
            ->call('deleteMessage', $message->id)
            ->assertHasNoErrors()
            ->call('removeFollowerById', $followerId)
            ->assertHasNoErrors()
            ->call('toggleFollow')
            ->call('toggleFollow');

        ChatterSettings::$translator = null;
        ChatterSettings::$assistant = null;
    }

    public function test_portal_send_and_note_mode_guards(): void
    {
        $user = $this->staff();
        $order = Order::query()->create(['reference' => 'PORTAL-1', 'status' => 'draft']);
        $this->actingAs($user);

        $panel = Livewire::test(ChatterPanel::class, [
            'subjectType' => $order->getMorphClass(),
            'subjectId' => $order->getKey(),
            'portal' => true,
        ]);

        $panel
            ->call('setMode', 'note')
            ->assertSet('mode', 'message')
            ->set('data.body', 'portal comment')
            ->call('send');

        $this->assertTrue($order->chatter()->messages($user)->pluck('kind')->contains('comment'));
    }
}
