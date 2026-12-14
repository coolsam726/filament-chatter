<?php

declare(strict_types=1);

namespace Coolsam\Chatter\Tests\Feature;

use Coolsam\Chatter\Actions\LaunchActivityPlanAction;
use Coolsam\Chatter\Chatter\Chatter;
use Coolsam\Chatter\Chatter\ChatterContext;
use Coolsam\Chatter\Chatter\ChatterRegistry;
use Coolsam\Chatter\Chatter\ChatterSettings;
use Coolsam\Chatter\ChatterPlugin;
use Coolsam\Chatter\Contracts\ChatterChannel;
use Coolsam\Chatter\Jobs\FetchLinkPreview;
use Coolsam\Chatter\Livewire\ChatterPanel;
use Coolsam\Chatter\Models\Activity;
use Coolsam\Chatter\Models\ActivityPlan;
use Coolsam\Chatter\Models\ActivityPlanLine;
use Coolsam\Chatter\Models\ActivityType;
use Coolsam\Chatter\Models\Alias;
use Coolsam\Chatter\Models\Attachment;
use Coolsam\Chatter\Models\Blacklist;
use Coolsam\Chatter\Models\CannedResponse;
use Coolsam\Chatter\Models\ChatterNotification;
use Coolsam\Chatter\Models\Follower;
use Coolsam\Chatter\Models\LinkPreview;
use Coolsam\Chatter\Models\Message;
use Coolsam\Chatter\Models\Preference;
use Coolsam\Chatter\Models\Reaction;
use Coolsam\Chatter\Models\ScheduledMessage;
use Coolsam\Chatter\Models\Subtype;
use Coolsam\Chatter\Models\Template;
use Coolsam\Chatter\Models\TrackingValue;
use Coolsam\Chatter\Policies\MessagePolicy;
use Coolsam\Chatter\Services\ChatterAuthorizer;
use Coolsam\Chatter\Services\ChatterService;
use Coolsam\Chatter\Services\InboundEmailHandler;
use Coolsam\Chatter\Services\LinkPreviewFetcher;
use Coolsam\Chatter\Services\MentionParser;
use Coolsam\Chatter\Services\NotificationDispatcher;
use Coolsam\Chatter\Services\ValueFormatter;
use Coolsam\Chatter\Support\ActorRef;
use Coolsam\Chatter\Support\ChatterChannels;
use Coolsam\Chatter\Tables\ChatterActivityColumn;
use Coolsam\Chatter\Tables\ManageFollowersBulkAction;
use Coolsam\Chatter\Tests\Models\Contact;
use Coolsam\Chatter\Tests\Models\Order;
use Coolsam\Chatter\Tests\Models\OrderItem;
use Coolsam\Chatter\Tests\Models\User;
use Coolsam\Chatter\Tests\TestCase;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

class GapChannel implements ChatterChannel
{
    public function key(): string
    {
        return 'sms';
    }

    public function send(Message $message, Model $recipient): void {}
}

class GapClosureTest extends TestCase
{
    private function staff(array $overrides = []): User
    {
        return User::query()->create(array_merge([
            'name' => 'Gap Staff',
            'email' => 'gap-'.Str::random(6).'@example.com',
            'is_internal' => true,
            'can_view' => true,
            'can_update' => true,
        ], $overrides));
    }

    public function test_chatter_service_plans_created_updated_and_templates(): void
    {
        Storage::fake('local');
        Mail::fake();

        $user = $this->staff();
        $assignee = $this->staff(['email' => 'assignee-gap@example.com']);
        $contact = Contact::query()->create(['name' => 'Buyer', 'email' => 'buyer@example.com']);
        $order = Order::query()->create([
            'reference' => 'GAP-1',
            'status' => 'draft',
            'assignee_id' => $assignee->id,
            'customer_id' => $contact->id,
        ]);
        $this->actingAs($user);

        $service = app(ChatterService::class);
        $config = Chatter::make(Order::class)
            ->logCreated()
            ->activityPlan('kickoff', [
                ['type' => 'todo', 'delay' => '2 hours', 'summary' => 'Start'],
                ['type' => 'call', 'delay' => '1 day'],
            ])
            ->primaryAttachment()
            ->inheritsFollowersFrom('customer', 'customer_id', ['discussions'])
            ->subscribeUsers('assignee_id')
            ->templateOn('status', 'thanks')
            ->subtype('child', 'Child', parentKey: 'note')
            ->track(['status']);

        ChatterRegistry::register(Order::class, $config);
        $service->ensureSubtypes($config);
        $service->ensureSubtypes(null);

        ChatterContext::withoutAll(fn () => $service->handleCreated($order));
        Order::withoutChatterSubscription(fn () => $service->handleCreated($order->fresh()));
        $service->handleCreated($order->fresh());

        Template::query()->create([
            'key' => 'thanks',
            'name' => 'Thanks',
            'body' => 'Status {{ $record->status }}',
            'mail_subject' => 'Sub {{ $record->status }}',
        ]);
        $fresh = $order->fresh();
        $fresh->forceFill(['status' => 'confirmed'])->save();
        $service->handleUpdated($fresh);

        Order::withoutChatterTracking(function () use ($service, $order): void {
            $service->handleUpdated($order->fresh());
        });

        $service->syncPlans($order);
        $this->assertGreaterThan(0, $service->launchPlan($order, 'kickoff')->count());
        $this->assertSame(0, $service->launchPlan($order, 'missing-plan-key')->count());

        $plan = ActivityPlan::query()->create(['key' => 'db-plan', 'name' => 'DB', 'subject_type' => '']);
        ActivityPlanLine::query()->create([
            'plan_id' => $plan->id,
            'type_key' => 'todo',
            'delay' => 'today',
            'summary' => 'From DB',
            'sort' => 0,
        ]);
        $this->assertGreaterThan(0, $service->launchPlan($order, 'db-plan')->count());

        $service->scheduleActivity($order, 'todo', due: 'tomorrow');
        $service->scheduleActivity($order, 'todo', due: 'next week');
        $service->scheduleActivity($order, 'todo', due: '3 weeks');
        $service->scheduleActivity($order, 'todo', due: '1 minute');
        $service->scheduleActivity($order, 'todo', due: '2 months');

        try {
            $service->scheduleActivity($order, 'nope-type');
            $this->fail('expected unknown type');
        } catch (ValidationException) {
            $this->assertTrue(true);
        }

        $fn = LaunchActivityPlanAction::make('kickoff')->getActionFunction();
        if (is_callable($fn)) {
            $fn($order);
        }
    }

    public function test_chatter_service_attach_auth_channels_and_related(): void
    {
        Storage::fake('local');
        $user = $this->staff();
        $order = Order::query()->create(['reference' => 'GAP-2', 'status' => 'draft']);
        $this->actingAs($user);
        $service = app(ChatterService::class);

        ChatterRegistry::register(Order::class, Chatter::make(Order::class)->primaryAttachment());

        $message = $service->post($order, 'attach me', authorize: false);
        $existing = $service->attach($order, [
            'name' => 'note.txt',
            'mime' => 'text/plain; charset=utf-8',
            'contents' => 'hello',
        ], $message, $user);
        $this->assertTrue($existing->is_primary);
        $this->assertSame($existing->id, $service->attach($order, $existing, $message)->id);
        $service->attach($order, UploadedFile::fake()->create('doc.pdf', 20, 'application/pdf'), $message, $user);

        try {
            $service->attach($order, 'bad');
            $this->fail('expected invalid attachment');
        } catch (\InvalidArgumentException) {
            $this->assertTrue(true);
        }

        $orphan = Activity::query()->create([
            'subject_type' => null,
            'subject_id' => null,
            'activity_type_id' => ActivityType::query()->where('key', 'todo')->value('id'),
            'summary' => 'Loose',
            'status' => 'open',
            'due_at' => now()->addDay(),
        ]);
        $this->assertSame('unattached', $service->completeActivity($orphan, 'done')->subject_type);

        $activity = $service->scheduleActivity($order, 'todo', now()->addDay(), $user, 'With files');
        $service->completeActivity($activity, 'finished', [UploadedFile::fake()->create('a.txt', 1, 'text/plain')]);

        $other = $this->staff(['email' => 'other-gap@example.com']);
        $foreign = $service->post($order, 'not mine', author: $other, authorize: false);
        try {
            $service->editMessage($foreign, 'hack');
            $this->fail('expected deny');
        } catch (AccessDeniedHttpException) {
            $this->assertTrue(true);
        }
        try {
            $service->deleteMessage($foreign);
            $this->fail('expected deny');
        } catch (AccessDeniedHttpException) {
            $this->assertTrue(true);
        }

        RateLimiter::clear('chatter-post:'.$user->getAuthIdentifier());
        config(['chatter.rate_limit' => 1]);
        $service->post($order, 'one', authorize: true);
        try {
            $service->post($order, 'two', authorize: true);
            $this->fail('expected rate limit');
        } catch (ValidationException) {
            $this->assertTrue(true);
        }
        config(['chatter.rate_limit' => 30]);
        RateLimiter::clear('chatter-post:'.$user->getAuthIdentifier());

        Blacklist::query()->create(['email' => 'bad-gap@example.com']);
        $blocked = $this->staff(['email' => 'bad-gap@example.com']);
        $this->assertNotEmpty($service->blacklistedEmails([$blocked, 'skip', $user]));

        ChatterSettings::$channels = [GapChannel::class];
        $this->assertSame('sms', $service->post($order, 'sms body', recipients: [$user], kind: 'sms', authorize: false)->kind);
        ChatterSettings::$channels = [];

        $item = OrderItem::query()->make(['name' => 'Line', 'quantity' => 1]);
        $service->logRelatedChange($order, 'items', ['fields' => ['name'], 'title' => 'name', 'label' => 'Item'], 'added', $item, []);
        $service->logRelatedChange($order, 'items', ['fields' => ['name'], 'title' => null, 'label' => null], 'deleted', $item, []);
        Order::withoutChatterTracking(fn () => $service->logRelatedChange($order, 'items', ['fields' => []], 'updated', $order, []));
        ChatterRegistry::flush();
        $service->logRelatedChange($order, 'items', ['fields' => []], 'updated', $order, []);
        ChatterRegistry::discoverInstalledPanels();

        ScheduledMessage::query()->create([
            'subject_type' => Order::class,
            'subject_id' => 999999,
            'body' => 'gone',
            'scheduled_at' => now()->subMinute(),
            'kind' => 'comment',
        ]);
        $service->publishDueScheduled();

        $service->renderTemplate('Hi {{ $record->reference }}', $order);
        $service->renderTemplate('@php echo 1; @endphp', $order);
        $service->renderTemplate('{!! "x" !!}', $order);

        try {
            $service->sendTemplate($order, 'missing-tpl', authorize: false);
            $this->fail('expected missing template');
        } catch (ValidationException) {
            $this->assertTrue(true);
        }

        ActivityType::query()->where('key', 'email')->update(['delay_count' => 2, 'delay_unit' => 'hours']);
        $service->scheduleActivity($order, 'email', due: null);
        ActivityType::query()->where('key', 'email')->update(['delay_unit' => 'weeks']);
        $service->scheduleActivity($order, 'email', due: null);
    }

    public function test_panel_preview_and_activity_followups(): void
    {
        Storage::fake('local');
        $user = $this->staff();
        $order = Order::query()->create(['reference' => 'PREV-1', 'status' => 'draft']);
        $this->actingAs($user);

        $todo = ActivityType::query()->where('key', 'todo')->firstOrFail();
        $call = ActivityType::query()->where('key', 'call')->firstOrFail();
        $todo->update(['next_type_id' => $call->id]);

        $service = app(ChatterService::class);
        $message = $service->post($order, 'files', authorize: false);
        $a = $service->attach($order, ['name' => 'a.png', 'mime' => 'image/png', 'contents' => 'img'], $message, $user);
        $b = $service->attach($order, ['name' => 'b.png', 'mime' => 'image/png', 'contents' => 'img2'], $message, $user);
        Storage::disk('local')->put($a->path, 'img');
        Storage::disk('local')->put($b->path, 'img2');

        $panel = Livewire::test(ChatterPanel::class, [
            'subjectType' => $order->getMorphClass(),
            'subjectId' => $order->getKey(),
        ]);

        $panel
            ->call('openPreview', $a->id)
            ->assertSet('previewId', $a->id)
            ->call('showNextPreview')
            ->assertSet('previewId', $b->id)
            ->call('showPreviousPreview')
            ->assertSet('previewId', $a->id)
            ->call('showPreviousPreview')
            ->call('closePreview')
            ->assertSet('previewId', null)
            ->call('openPreview', 999999)
            ->assertHasNoErrors();

        $activity = $service->scheduleActivity($order, 'todo', now()->addDay(), $user, 'Chain');
        $panel
            ->set('activityType', 'todo')
            ->set('activitySummary', 'Done next')
            ->set('activityDue', now()->addDay()->toDateTimeString())
            ->set('activityAssignee', json_encode(ActorRef::from($user)))
            ->call('scheduleActivity', 'done_next')
            ->assertHasNoErrors()
            ->call('complete', $activity->id, 'ok')
            ->assertHasNoErrors();

        $instance = $panel->instance();
        $instance->externalAction();
        $instance->internalAction();
        $instance->noteAction();
        $instance->activityAction();
        $instance->editMessageAction();
        $instance->completeWithNoteAction();
        $instance->searchAction();
        $instance->followersAction();
        $instance->filesAction();

        $openForNote = $service->scheduleActivity($order, 'todo', now()->addDay(), $user, 'For feedback');
        $panel
            ->mountAction('completeWithNote', ['activityId' => $openForNote->id])
            ->callMountedAction(['feedback' => 'Closed out'])
            ->assertHasNoErrors();

        $followersAction = $instance->followersAction();
        $followersAction->call(['add' => $user->getMorphClass().'|'.$user->id]);
        $followersAction->call(['add' => 'Nope|1']);
        $followersAction->call([]);

        ChatterSettings::$translator = null;
        ChatterSettings::$assistant = null;
        $panel->call('translate', $message->id)->call('draftWithAssistant')->call('summarize');
    }

    public function test_notifications_inbound_link_preview_and_authorizer(): void
    {
        Storage::fake('local');
        Mail::fake();
        Http::fake([
            'https://example.com/*' => Http::response('<html><title></title><meta property="og:title" content="OG" /><meta name="description" content="" /></html>', 200),
            'https://fail.example.com/*' => Http::response('nope', 500),
        ]);

        $user = $this->staff();
        $order = Order::query()->create(['reference' => 'AUTH-1', 'status' => 'draft']);
        $this->actingAs($user);

        $authorizer = app(ChatterAuthorizer::class);
        $this->assertFalse($authorizer->isInternal(new class implements Authenticatable
        {
            public function getAuthIdentifierName()
            {
                return 'id';
            }

            public function getAuthIdentifier()
            {
                return 1;
            }

            public function getAuthPasswordName()
            {
                return 'password';
            }

            public function getAuthPassword()
            {
                return '';
            }

            public function getRememberToken()
            {
                return null;
            }

            public function setRememberToken($value): void {}

            public function getRememberTokenName()
            {
                return '';
            }
        }));

        app(ChatterService::class)->post($order, 'policy', authorize: false);
        $this->assertFalse((new MessagePolicy)->update($user, new Message(['author_id' => null])));

        Preference::query()->create([
            'user_type' => $user->getMorphClass(),
            'user_id' => $user->getKey(),
            'channel' => 'mail',
        ]);
        config(['chatter.force_queue' => true]);
        $dispatcher = app(NotificationDispatcher::class);
        $withMail = app(ChatterService::class)->post($order, 'notify', recipients: [$user], authorize: false);
        $dispatcher->fanout($withMail, [$user]);
        config(['chatter.force_queue' => false]);

        ChatterNotification::query()->create([
            'message_id' => $withMail->id,
            'recipient_type' => Contact::class,
            'recipient_id' => 99999,
            'channel' => 'mail',
            'status' => 'pending',
        ]);
        $contact = Contact::query()->create(['name' => 'NoMail']);
        ChatterNotification::query()->create([
            'message_id' => $withMail->id,
            'recipient_type' => $contact->getMorphClass(),
            'recipient_id' => $contact->id,
            'channel' => 'mail',
            'status' => 'pending',
        ]);
        $dispatcher->fanout($withMail, []);
        $dispatcher->recordBounce(ChatterNotification::query()->latest('id')->value('id') ?? 0, 'bounce');

        Blacklist::query()->create(['email' => strtolower($user->email)]);
        $dispatcher->fanout(
            app(ChatterService::class)->post($order, 'blocked', recipients: [$user], authorize: false),
            [$user],
        );

        $fetcher = app(LinkPreviewFetcher::class);
        ChatterSettings::$resolveHostIps = fn (string $host): array => match ($host) {
            'example.com', 'fail.example.com' => ['93.184.216.34'],
            default => ['127.0.0.1'],
        };
        $msg = app(ChatterService::class)->post($order, 'see https://example.com/page and ftp://x', authorize: false);
        $fetcher->queueFor($msg);
        $preview = LinkPreview::query()->where('message_id', $msg->id)->first();
        $this->assertNotNull($preview);
        $fetcher->fill($preview);
        $bad = $preview->fresh();
        $bad->url = 'not-a-url';
        $bad->status = 'pending';
        $fetcher->fill($bad);
        $fail = LinkPreview::query()->create([
            'message_id' => $msg->id,
            'url' => 'https://fail.example.com/x',
            'status' => 'pending',
        ]);
        $fetcher->fill($fail);
        (new FetchLinkPreview($fail->id))->handle($fetcher);
        (new FetchLinkPreview(999999))->handle($fetcher);
        ChatterSettings::$resolveHostIps = fn (): array => [];
        $this->assertFalse($fetcher->isPublicHttpUrl('https://example.com'));
        ChatterSettings::$resolveHostIps = null;
        $this->assertFalse($fetcher->isPublicHttpUrl('http://127.0.0.1/x'));
        $this->assertFalse($fetcher->isPublicHttpUrl('https:///nohost'));

        $handler = app(InboundEmailHandler::class);
        $this->assertNull($handler->ingest("From: nobody\n\nHi"));
        ChatterSettings::$mailDomain = 'example.com';
        Alias::query()->create([
            'local_part' => 'orders',
            'target_subject_type' => Order::class,
            'subject_type' => $order->getMorphClass(),
            'subject_id' => $order->id,
            'policy' => 'everyone',
        ]);
        $posted = $handler->ingest("From: Someone <someone@example.com>\nTo: orders@example.com\nSubject: Hello\nMessage-ID: <gap@b>\n\nBody here");
        if ($posted instanceof Message) {
            $posted->update(['email_message_id' => '<gap@b>']);
            $handler->ingest("From: Someone <someone@example.com>\nTo: orders@example.com\nSubject: Re: Hello\nIn-Reply-To: <gap@b>\n\n continued");
        }
        Alias::query()->create([
            'local_part' => 'private',
            'target_subject_type' => Order::class,
            'policy' => 'followers',
            'subject_type' => $order->getMorphClass(),
            'subject_id' => $order->id,
        ]);
        $this->assertNull($handler->ingest("From: stranger@example.com\nTo: private@example.com\nSubject: X\n\nNope"));
    }

    public function test_message_attachment_and_helper_branches(): void
    {
        Storage::fake('local');
        $user = $this->staff();
        $order = Order::query()->create(['reference' => 'MOD-1', 'status' => 'draft']);
        $this->actingAs($user);
        $service = app(ChatterService::class);
        $message = $service->post($order, "Status: draft → confirmed\nextra", authorize: false);
        $message->forceFill(['email_from' => 'sys@example.com', 'author_id' => null, 'author_type' => null])->save();
        $this->assertSame('sys@example.com', $message->fresh()->authorName());
        $message->parent();
        $message->replies();

        $activitySubtype = Subtype::query()->where('key', 'activities')->first();
        $eventMessage = new Message([
            'kind' => 'system',
            'body' => '<p>Call</p><p>Summary</p><p>Feedback</p>',
            'subtype_id' => $activitySubtype?->id,
        ]);
        $eventMessage->setRelation('subtype', $activitySubtype);
        $this->assertIsArray($eventMessage->activityEvent());
        $legacy = new Message(['body' => "Name: old → new\nmore\nBad → only\n: missing\nLabel: only"]);
        $this->assertNotEmpty($legacy->trackingChanges());
        $this->assertTrue($message->trackingChangeIsLong(str_repeat('a', 80), 'b'));
        $this->assertSame('Updated', (new Message(['body' => '', 'kind' => 'system']))->historyVerb());

        $attachment = $service->attach($order, ['name' => 'x.txt', 'mime' => 'text/plain; charset=utf-8', 'contents' => 'z'], $message, $user);
        Storage::disk('local')->put($attachment->path, 'z');
        $this->assertTrue($attachment->isPlainText());
        $this->assertTrue($attachment->isPreviewable());
        $this->assertSame('z', $attachment->contents());
        $attachment->message();
        $attachment->uploader();
        $attachment->subject();
        $this->assertFalse((new Attachment(['path' => '', 'mime' => 'image/png', 'disk' => 'local', 'name' => 'x']))->isStored());
        $this->assertNull((new Attachment(['path' => 'missing', 'disk' => 'local', 'name' => 'x', 'mime' => 'text/plain']))->contents());

        (new Reaction)->message();
        (new Reaction)->actor();
        (new TrackingValue)->message();
        (new LinkPreview)->message();
        (new ActivityPlan)->lines();
        (new ActivityPlanLine)->plan();
        (new ScheduledMessage)->subject();
        (new ScheduledMessage)->author();
        (new ScheduledMessage)->parent();
        (new ScheduledMessage)->postedMessage();
        (new Alias)->subject();
        (new Alias)->owner();
        (new Preference)->user();
        (new Follower)->subject();
        (new Follower)->actor();
        (new Follower)->subtypes();
        (new ActivityType)->nextType();
        (new ActivityType)->template();
        new CannedResponse;
        new Blacklist;

        $formatter = app(ValueFormatter::class);
        $config = Chatter::make(Order::class);
        $formatter->format($order, $config, 'nope_id', 1, 2, 0);
        $formatter->format($order, $config, 'customer_id', null, null, 1);
        $formatter->format($order, $config, 'flag', true, false, 2);
        $formatter->format($order, $config, 'obj', new \stdClass, new \stdClass, 3);

        $parser = app(MentionParser::class);
        $this->assertSame([], $parser->modelsFromHtml('<p>no</p>'));
        $this->assertNull($parser->resolveId('nocolon'));
        $this->assertNull($parser->resolveId('missing:1'));
        ChatterSettings::$mentionables['bad'] = ['model' => \stdClass::class, 'columns' => ['name']];
        $this->assertNull($parser->resolveId('bad:1'));

        $this->assertNull(ChatterChannels::decode(rtrim(strtr(base64_encode('Nope|1'), '+/', '-_'), '=')));
        ChatterActivityColumn::make();
        ChatterPlugin::make()->internalUsing(fn () => true)->settingsNavigation(true);

        $bulk = ManageFollowersBulkAction::make();
        $schemaProp = new \ReflectionProperty($bulk, 'schema');
        $schemaProp->setAccessible(true);
        $schema = $schemaProp->getValue($bulk);
        $components = is_callable($schema) ? $schema() : $schema;
        foreach ((array) $components as $component) {
            if (! method_exists($component, 'getOptions')) {
                continue;
            }
            config(['auth.providers.users.model' => 'Missing\\User']);
            $component->getOptions();
            config(['auth.providers.users.model' => User::class]);
            $component->getOptions();
        }

        $action = $bulk->getActionFunction();
        $this->assertIsCallable($action);
        config(['auth.providers.users.model' => 'Missing\\User']);
        $action(Order::query()->whereKey($order->id)->get(), ['operation' => 'add', 'user_id' => 1]);
        config(['auth.providers.users.model' => User::class]);
        $action(Order::query()->whereKey($order->id)->get(), ['operation' => 'add', 'user_id' => 999999]);
        $action(Order::query()->whereKey($order->id)->get(), ['operation' => 'add', 'user_id' => $user->id]);
        $action(Order::query()->whereKey($order->id)->get(), ['operation' => 'remove', 'user_id' => $user->id]);
        $action(new Collection([new Contact]), ['operation' => 'add', 'user_id' => $user->id]);
    }
}
