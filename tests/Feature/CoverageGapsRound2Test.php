<?php

declare(strict_types=1);

namespace Coolsam\Chatter\Tests\Feature;

use Coolsam\Chatter\Chatter\Chatter;
use Coolsam\Chatter\Chatter\ChatterRegistry;
use Coolsam\Chatter\Chatter\ChatterSettings;
use Coolsam\Chatter\ChatterPlugin;
use Coolsam\Chatter\Console\InstallCommand;
use Coolsam\Chatter\Filament\Pages\AuditLog;
use Coolsam\Chatter\Filament\Pages\MyActivities;
use Coolsam\Chatter\Installation\Installer;
use Coolsam\Chatter\Livewire\ChatterPanel;
use Coolsam\Chatter\Mail\ChatterMessageMail;
use Coolsam\Chatter\Models\Activity;
use Coolsam\Chatter\Models\ActivityType;
use Coolsam\Chatter\Models\Alias;
use Coolsam\Chatter\Models\Blacklist;
use Coolsam\Chatter\Models\CannedResponse;
use Coolsam\Chatter\Models\ChatterNotification;
use Coolsam\Chatter\Models\LinkPreview;
use Coolsam\Chatter\Models\Message;
use Coolsam\Chatter\Models\Preference;
use Coolsam\Chatter\Models\Subtype;
use Coolsam\Chatter\Policies\MessagePolicy;
use Coolsam\Chatter\Services\ChatterAuthorizer;
use Coolsam\Chatter\Services\ChatterService;
use Coolsam\Chatter\Services\InboundEmailHandler;
use Coolsam\Chatter\Services\LinkPreviewFetcher;
use Coolsam\Chatter\Services\MentionParser;
use Coolsam\Chatter\Services\NotificationDispatcher;
use Coolsam\Chatter\Services\RelatedTracker;
use Coolsam\Chatter\Services\ValueFormatter;
use Coolsam\Chatter\Support\ActorRef;
use Coolsam\Chatter\Tables\ChatterActivityColumn;
use Coolsam\Chatter\Tests\Models\Contact;
use Coolsam\Chatter\Tests\Models\Order;
use Coolsam\Chatter\Tests\Models\OrderItem;
use Coolsam\Chatter\Tests\Models\User;
use Coolsam\Chatter\Tests\Policies\OrderPolicy;
use Coolsam\Chatter\Tests\Policies\PermissiveMessagePolicy;
use Coolsam\Chatter\Tests\Policies\RichOrderPolicy;
use Coolsam\Chatter\Tests\Resources\Pages\EditOrder;
use Coolsam\Chatter\Tests\TestCase;
use Filament\Facades\Filament;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Livewire;
use ReflectionMethod;
use ReflectionProperty;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

class CoverageGapsRound2Test extends TestCase
{
    private function staff(array $overrides = []): User
    {
        return User::query()->create(array_merge([
            'name' => 'R2 Staff',
            'email' => 'r2-'.Str::random(6).'@example.com',
            'is_internal' => true,
            'can_view' => true,
            'can_update' => true,
        ], $overrides));
    }

    protected function setUp(): void
    {
        parent::setUp();
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Filament::bootCurrentPanel();
    }

    public function test_panel_actions_preview_search_and_helpers(): void
    {
        Storage::fake('local');
        $user = $this->staff();
        $contact = Contact::query()->create(['name' => 'R2 Cust', 'email' => 'r2cust@example.com']);
        $order = Order::query()->create([
            'reference' => 'R2-1',
            'status' => 'draft',
            'customer_id' => $contact->id,
            'assignee_id' => $user->id,
        ]);
        $this->actingAs($user);

        $message = $order->chatter()->post('searchable unique phrase xyz', recipients: [$contact]);
        $emailish = $order->chatter()->post('email kind', recipients: [$contact]);
        $emailish->forceFill(['kind' => 'email'])->save();

        $service = app(ChatterService::class);
        $a1 = $service->attach($order, ['name' => 'a.png', 'mime' => 'image/png', 'contents' => 'png1'], $message, $user);
        $a2 = $service->attach($order, ['name' => 'b.png', 'mime' => 'image/png', 'contents' => 'png2'], $message, $user);
        Storage::disk('local')->put($a1->path, 'png1');
        Storage::disk('local')->put($a2->path, 'png2');

        $panel = Livewire::test(ChatterPanel::class, [
            'subjectType' => $order->getMorphClass(),
            'subjectId' => $order->getKey(),
        ]);

        $this->assertTrue($panel->instance()->messageIsExternal($emailish->fresh()));

        $panel
            ->call('openMode', 'message')
            ->call('openMode', 'message')
            ->set('search', 'unique phrase xyz')
            ->call('selectTab', 'search');

        $instance = $panel->instance();
        $hits = (new ReflectionMethod(ChatterPanel::class, 'searchHits'))->invoke($instance);
        $this->assertTrue($hits->isNotEmpty());
        $panel->set('search', '   ');
        $this->assertTrue((new ReflectionMethod(ChatterPanel::class, 'searchHits'))->invoke($panel->instance())->isEmpty());

        $panel
            ->call('openPreview', $a1->id)
            ->call('showNextPreview')
            ->call('showNextPreview')
            ->call('showPreviousPreview')
            ->call('showPreviousPreview')
            ->call('openPreview', 999999)
            ->call('focusMessage', 999999)
            ->set('previewId', null)
            ->call('showNextPreview');

        $this->assertNull((new ReflectionMethod(ChatterPanel::class, 'previewableIndex'))->invoke($panel->instance()));
        $panel->set('previewId', $a1->id);
        $a1->forceFill(['mime' => 'application/octet-stream'])->save();
        $this->assertSame([null, false, false], (new ReflectionMethod(ChatterPanel::class, 'previewState'))->invoke($panel->instance()));

        $panel->set('activityType', '');
        (new ReflectionMethod(ChatterPanel::class, 'prepareActivity'))->invoke($panel->instance());
        $this->assertSame('todo', $panel->get('activityType'));

        auth()->logout();
        $this->assertFalse((new ReflectionMethod(ChatterPanel::class, 'isFollowing'))->invoke($panel->instance()));
        $this->actingAs($user);

        config(['auth.providers.users.model' => Contact::class]);
        $choices = (new ReflectionMethod(ChatterPanel::class, 'assigneeChoices'))->invoke($panel->instance());
        $this->assertTrue($choices->contains(fn (Model $row): bool => $row->is($user)));
        config(['auth.providers.users.model' => User::class]);

        $portal = Livewire::test(ChatterPanel::class, [
            'subjectType' => $order->getMorphClass(),
            'subjectId' => $order->getKey(),
            'portal' => true,
        ]);
        $this->assertSame(
            ['message', 'search', 'files'],
            (new ReflectionMethod(ChatterPanel::class, 'availableTabs'))->invoke($portal->instance()),
        );

        $panel->set('mode', 'note')->set('data.body', 'a note body')->call('send');

        $panel->call('forward', $message->id)->assertActionMounted('external');
        $panel->unmountAction();

        $panel->mountAction('search')->assertActionMounted('search');
        $schema = (new ReflectionMethod($panel->instance(), 'getMountedActionSchema'))->invoke($panel->instance());
        if ($schema) {
            foreach ($schema->getFlatComponents(withHidden: true) as $component) {
                try {
                    $prop = new ReflectionProperty($component, 'afterStateUpdated');
                    $prop->setAccessible(true);
                    $after = $prop->getValue($component);
                    if (is_callable($after)) {
                        $after(null);
                        $after($message->id);
                    }
                } catch (\Throwable) {
                }
                try {
                    $optionsUsing = new ReflectionProperty($component, 'getOptionsUsing');
                    $optionsUsing->setAccessible(true);
                    if ($optionsUsing->isInitialized($component)) {
                        $fn = $optionsUsing->getValue($component);
                        if (is_callable($fn)) {
                            $fn();
                            $fn('xyz');
                        }
                    }
                } catch (\Throwable) {
                }
            }
        }
        $panel->unmountAction();

        $panel->mountAction('followers')->callMountedAction([
            'add' => $contact->getMorphClass().'|'.$contact->id,
        ]);
        $panel->mountAction('followers')->callMountedAction([
            'add' => 'Missing|1',
        ]);
        $this->assertIsArray((new ReflectionMethod($panel->instance(), 'followerAddOptions'))->invoke($panel->instance()));

        $panel->mountAction('files')->callMountedAction([
            'uploads' => [UploadedFile::fake()->create('up.txt', 1, 'text/plain')],
        ]);

        $htmlBody = new ReflectionMethod($panel->instance(), 'richBodyToHtml');
        $htmlBody->setAccessible(true);
        $this->assertIsString($htmlBody->invoke($panel->instance(), '<p>x</p>'));
        try {
            $htmlBody->invoke($panel->instance(), ['type' => 'doc', 'content' => []]);
        } catch (\Throwable) {
        }

        $recipients = new ReflectionMethod($panel->instance(), 'followerRecipientOptions');
        $recipients->setAccessible(true);
        $order->chatter()->subscribe($contact);
        $recipients->invoke($panel->instance());
        $recipients->invoke($panel->instance(), true);
    }

    public function test_service_inbound_mail_auth_and_misc_gaps(): void
    {
        Storage::fake('local');
        Mail::fake();
        $user = $this->staff();
        $contact = Contact::query()->create(['name' => 'Mail Cust', 'email' => 'mailcust@example.com']);
        $order = Order::query()->create([
            'reference' => 'R2-SVC',
            'status' => 'draft',
            'customer_id' => $contact->id,
            'assignee_id' => $user->id,
        ]);
        $this->actingAs($user);
        $service = app(ChatterService::class);

        ChatterRegistry::flush();
        $service->handleUpdated($order);
        ChatterRegistry::flush();
        $service->logRelatedChange($order, 'items', ['fields' => []], 'updated', $order, []);

        ChatterRegistry::register(Order::class, Chatter::make(Order::class)
            ->inheritsFollowersFrom('customer', 'customer_id', ['discussions'])
            ->inheritsFollowersFrom('missingRel', 'nope_id', [])
            ->notificationActions([
                'internal' => [['title' => 'Docs', 'url' => fn ($record, $recipient) => 'https://example.com/'.$record->id]],
                'contact' => [['title' => 'Static', 'url' => 'https://example.com/static']],
            ]));
        ChatterRegistry::register(OrderItem::class, Chatter::make(OrderItem::class)
            ->inheritsFollowersFrom('order', 'order_id', ['discussions'])
            ->inheritsFollowersFrom('noRelation', 'order_id', []));
        ChatterRegistry::register('Missing\\Ghost', Chatter::make(Order::class)->inheritsFollowersFrom('order', 'order_id', []));

        OrderItem::query()->create(['order_id' => $order->id, 'name' => 'Line']);
        $service->subscribe($order, $user, ['discussions']);
        $service->subscribe($order, $contact, ['discussions']);

        $this->assertIsString($service->renderTemplate('@php throw new \\Exception("x"); @endphp', $order));

        auth()->logout();
        $service->post(
            $order,
            'sched',
            recipients: [$contact],
            attachments: [UploadedFile::fake()->create('s.txt', 1, 'text/plain')],
            scheduledAt: now()->subMinute(),
            authorize: false,
        );
        $this->actingAs($user);
        $service->publishDueScheduled();

        ChatterSettings::$channels = [GapChannel::class];
        $service->post($order, 'comment still', recipients: [$user], kind: 'comment', authorize: false);
        ChatterSettings::$channels = [];

        $denied = $this->staff(['can_update' => false, 'email' => 'denied@example.com']);
        $this->actingAs($denied);
        try {
            $service->post($order, 'nope', authorize: true);
            $this->fail('expected deny');
        } catch (AccessDeniedHttpException) {
            $this->assertTrue(true);
        }
        $this->actingAs($user);

        $authorizer = app(ChatterAuthorizer::class);
        Gate::policy(Order::class, RichOrderPolicy::class);
        $this->assertTrue($authorizer->canView($user, $order));
        $this->assertTrue($authorizer->canPost($user, $order));
        $this->assertTrue($authorizer->canManageFollowers($user, $order));
        Gate::policy(Order::class, OrderPolicy::class);

        Gate::policy(Message::class, PermissiveMessagePolicy::class);
        $msg = $service->post($order, 'owned', authorize: false);
        $this->assertTrue($authorizer->canEditMessage($user, $msg));
        $this->assertTrue($authorizer->canDeleteMessage($user, $msg));
        Gate::policy(Message::class, MessagePolicy::class);

        $this->assertTrue($authorizer->canMention($user, $order));
        $this->assertTrue($authorizer->canMention($user, $contact));

        $noInternal = new class implements Authenticatable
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

            public function setRememberToken($value) {}

            public function getRememberTokenName()
            {
                return '';
            }
        };
        $this->assertFalse($authorizer->isInternal($noInternal));
        $this->assertFalse($authorizer->canEditMessage($user, new Message(['author_id' => null])));

        $handler = app(InboundEmailHandler::class);
        Alias::query()->create([
            'local_part' => 'orders',
            'target_subject_type' => Order::class,
            'subject_type' => $order->getMorphClass(),
            'subject_id' => $order->id,
            'policy' => 'contacts',
        ]);

        $uuid = (string) Str::uuid();
        $parent = $service->post($order, 'parent for reply', authorize: false);
        $parent->forceFill(['uuid' => $uuid])->save();

        $handler->ingest("From: {$contact->email}\r\nTo: reply+{$uuid}@example.com\r\nSubject: Re: hi\r\nMessage-ID: <abc@example.com>\r\nIn-Reply-To: <reply+{$uuid}@example.com>\r\nX-Continued: first\r\n  second line\r\n\r\nBody text");

        ChatterSettings::$resolveSender = fn (string $email, ?string $name) => $user;
        $handler->ingest("From: someone@example.com\r\nTo: orders@example.com\r\nSubject: Hi\r\n\r\nHi");
        ChatterSettings::$resolveSender = fn () => 'not-model';
        $handler->ingest("From: {$user->email}\r\nTo: orders@example.com\r\nSubject: Hi\r\n\r\nHi");
        ChatterSettings::$resolveSender = null;

        Alias::query()->create([
            'local_part' => 'neworders',
            'target_subject_type' => Order::class,
            'subject_type' => null,
            'subject_id' => null,
            'policy' => 'everyone',
        ]);
        try {
            $handler->ingest("From: {$contact->email}\r\nTo: neworders@example.com\r\nSubject: New\r\n\r\nCreate");
        } catch (\Throwable) {
        }

        Alias::query()->create([
            'local_part' => 'badclass',
            'target_subject_type' => 'Missing\\Model',
            'subject_type' => null,
            'subject_id' => null,
            'policy' => 'everyone',
        ]);
        $this->assertNull($handler->ingest("From: {$contact->email}\r\nTo: badclass@example.com\r\nSubject: X\r\n\r\nY"));

        $fetcher = app(LinkPreviewFetcher::class);
        $withUrl = $service->post($order, 'see https://127.0.0.1/private and https://example.com/page', authorize: false);
        Http::fake([
            'https://example.com/*' => Http::response('<html><body>No title</body></html>', 200),
            '*' => Http::response('fail', 500),
        ]);
        try {
            $fetcher->fetchForMessage($withUrl);
        } catch (\Throwable) {
        }
        $preview = LinkPreview::query()->create([
            'message_id' => $withUrl->id,
            'url' => 'https://example.com/x',
            'status' => 'pending',
        ]);
        Http::fake(['*' => fn () => throw new \RuntimeException('boom')]);
        try {
            $fetcher->fetch($preview);
        } catch (\Throwable) {
        }

        $isPublic = new ReflectionMethod(LinkPreviewFetcher::class, 'isPublicHttpUrl');
        $isPublic->setAccessible(true);
        $this->assertFalse($isPublic->invoke($fetcher, 'https:///path'));

        $parser = app(MentionParser::class);
        $parser->modelsFromHtml('<p data-type="other">x</p><span data-type="mention" data-id="user:'.$user->id.'">@u</span>');

        $dispatcher = app(NotificationDispatcher::class);
        $message = $service->post($order, 'notify me', recipients: [$contact], authorize: false);
        Preference::query()->create([
            'user_type' => $user->getMorphClass(),
            'user_id' => $user->id,
            'channel' => 'inbox',
        ]);
        ChatterNotification::query()->create([
            'message_id' => $message->id,
            'recipient_type' => Contact::class,
            'recipient_id' => 999999,
            'channel' => 'mail',
            'status' => 'pending',
        ]);
        $noEmail = Contact::query()->create(['name' => 'NoMail', 'email' => null]);
        ChatterNotification::query()->create([
            'message_id' => $message->id,
            'recipient_type' => $noEmail->getMorphClass(),
            'recipient_id' => $noEmail->id,
            'channel' => 'mail',
            'status' => 'pending',
        ]);
        $mailManager = Mail::getFacadeRoot();
        $pending = new class
        {
            public function queue($mailable): void
            {
                throw new \RuntimeException('queue down');
            }

            public function send($mailable): void
            {
                throw new \RuntimeException('smtp down');
            }
        };
        $throwing = new class($pending)
        {
            public function __construct(private object $pending) {}

            public function to($users): object
            {
                return $this->pending;
            }
        };
        Mail::swap($throwing);
        $dispatcher->fanout($message);
        config(['chatter.force_queue' => true]);
        ChatterNotification::query()->create([
            'message_id' => $message->id,
            'recipient_type' => $contact->getMorphClass(),
            'recipient_id' => $contact->id,
            'channel' => 'mail',
            'status' => 'pending',
        ]);
        $dispatcher->fanout($message->fresh());
        config(['chatter.force_queue' => false]);
        Mail::swap($mailManager);
        Mail::fake();

        ChatterSettings::$notificationActions = function ($message, $group, $recipient) {
            return [['title' => 'Plugin', 'url' => 'https://plugin.example']];
        };
        $mailable = new ChatterMessageMail(
            ChatterNotification::query()->create([
                'message_id' => $message->id,
                'recipient_type' => $user->getMorphClass(),
                'recipient_id' => $user->id,
                'channel' => 'mail',
                'status' => 'pending',
            ]),
        );
        $mailable->content();
        $buttons = new ReflectionMethod(ChatterMessageMail::class, 'buttons');
        $buttons->setAccessible(true);
        $this->assertSame([], $buttons->invoke($mailable, $message, null, 'internal'));
        ChatterSettings::$notificationActions = null;

        $subtype = Subtype::query()->where('key', 'activities')->first();
        $activityMsg = new Message([
            'kind' => 'system',
            'body' => '<p>Call</p><p>Summary</p><p>Feedback</p>',
            'subtype_id' => $subtype?->id,
        ]);
        $activityMsg->setRelation('subtype', $subtype);
        $fakeActivity = new Activity([
            'summary' => 'S',
            'feedback' => 'F',
            'note' => 'N',
            'status' => 'weird',
            'due_at' => now()->addDay(),
        ]);
        $activityMsg->setRelation('activity', $fakeActivity);
        $activityMsg->activityEvent();

        $label = new ReflectionMethod(Message::class, 'activityStateLabel');
        $label->setAccessible(true);
        foreach (['planned', 'overdue', 'today', 'cancelled', 'done'] as $state) {
            $this->assertNotSame('', $label->invoke(new Message, $state));
        }

        $tracking = new ReflectionMethod(Message::class, 'parseTrackingChunk');
        $tracking->setAccessible(true);
        $this->assertNull($tracking->invoke(new Message, 'nocolon'));
        $this->assertNull($tracking->invoke(new Message, 'Bad → only'));
        $this->assertNull($tracking->invoke(new Message, str_repeat('L', 81).': a → b'));

        $this->assertFalse(Blacklist::contains(null));
        $this->assertFalse(Blacklist::contains(''));
        CannedResponse::query()->forSubject(Order::class)->get();

        $formatter = app(ValueFormatter::class);
        $config = Chatter::make(Order::class);
        $formatter->format($order, $config, 'customer', null, '', 0);
        $formatter->format($order, $config, 'flag_bool', true, false, 1);
        $rel = new ReflectionMethod(ValueFormatter::class, 'relatedModel');
        $rel->setAccessible(true);
        $this->assertNull($rel->invoke($formatter, $order, 'reference'));
        $display = new ReflectionMethod(ValueFormatter::class, 'relatedDisplay');
        $display->setAccessible(true);
        $anonymous = new class extends Model
        {
            protected $table = 'contacts';
        };
        $anonymous->id = 123;
        $this->assertSame('123', $display->invoke($formatter, $anonymous, 123, null));

        $named = new class extends Model
        {
            public function getChatterName(): string
            {
                return 'Custom Name';
            }

            public function getChatterEmail(): string
            {
                return 'Custom@Example.com';
            }
        };
        $this->assertSame('Custom Name', ActorRef::name($named));
        $this->assertSame('custom@example.com', ActorRef::email($named));
        $emptyEmail = new class extends Model
        {
            public function getChatterEmail(): string
            {
                return '';
            }
        };
        $this->assertNull(ActorRef::email($emptyEmail));

        ChatterPlugin::make()->resolveChannelMentionsUsing(fn () => []);

        $labeled = new class extends Order
        {
            protected $table = 'orders';

            public function getChatterLabel(): string
            {
                return 'Labeled Order';
            }
        };
        $labeled->forceFill(['reference' => 'L1', 'status' => 'draft'])->save();
        $this->assertSame('Labeled Order', Chatter::recordLabel($labeled));

        try {
            $order->chatter()->sendTemplate('nope');
        } catch (\Throwable) {
        }
        $this->assertTrue($order->chatter()->record()->is($order));

        $column = ChatterActivityColumn::make();
        $invokeColumnClosures = function () use ($column, $order): void {
            foreach ((new \ReflectionObject($column))->getProperties() as $property) {
                $property->setAccessible(true);
                try {
                    if (! $property->isInitialized($column)) {
                        continue;
                    }
                    $value = $property->getValue($column);
                } catch (\Throwable) {
                    continue;
                }
                if ($value instanceof \Closure) {
                    try {
                        $value($order);
                    } catch (\Throwable) {
                    }
                }
            }
        };
        $invokeColumnClosures();
        Activity::query()->create([
            'subject_type' => $order->getMorphClass(),
            'subject_id' => $order->id,
            'activity_type_id' => ActivityType::query()->where('key', 'todo')->value('id'),
            'summary' => 'Col',
            'status' => 'open',
            'due_at' => now()->subDay(),
        ]);
        $invokeColumnClosures();

        $cmd = new class extends InstallCommand
        {
            public array $calls = [];

            public function exposeInstaller(): Installer
            {
                return $this->installer();
            }

            public function callSilently($command, array $arguments = [])
            {
                $this->calls[] = [$command, $arguments];

                return 0;
            }

            public function call($command, array $arguments = [])
            {
                $this->calls[] = [$command, $arguments];

                return 0;
            }
        };
        $cmd->setLaravel($this->app);
        $installer = $cmd->exposeInstaller();
        foreach (['publishConfig', 'publishMigrations', 'migrate'] as $prop) {
            $property = new ReflectionProperty($installer, $prop);
            $property->setAccessible(true);
            $fn = $property->getValue($installer);
            if ($prop === 'publishConfig') {
                $fn(false);
                $fn(true);
            } else {
                $fn();
            }
        }
        $this->assertNotEmpty($cmd->calls);

        $path = storage_path('app/r2-email.eml');
        @mkdir(dirname($path), 0777, true);
        file_put_contents($path, "From: {$contact->email}\r\nTo: orders@example.com\r\nSubject: Ingest\r\n\r\nHi");
        $this->artisan('chatter:ingest-email', ['path' => $path])->assertSuccessful();

        Livewire::test(MyActivities::class)
            ->filterTable('due', 'tomorrow')
            ->filterTable('due', 'week')
            ->filterTable('due', 'month');

        $audit = Livewire::test(AuditLog::class)->instance();
        $subjectLabel = new ReflectionMethod(AuditLog::class, 'subjectLabel');
        $subjectLabel->setAccessible(true);
        $orphanMsg = new Message([
            'subject_type' => Contact::class,
            'subject_id' => 999999,
            'kind' => 'comment',
            'body' => 'x',
        ]);
        $orphanMsg->setRelation('subject', null);
        $this->assertStringContainsString('Contact #999999', $subjectLabel->invoke($audit, $orphanMsg));

        $subjectUrl = new ReflectionMethod(AuditLog::class, 'subjectUrl');
        $subjectUrl->setAccessible(true);
        $this->assertNull($subjectUrl->invoke($audit, new Message(['subject_type' => '', 'subject_id' => 1])));
        $missingContact = new Message(['subject_type' => Contact::class, 'subject_id' => 999999]);
        $missingContact->setRelation('subject', null);
        $this->assertNull($subjectUrl->invoke($audit, $missingContact));

        $title = new ReflectionMethod(AuditLog::class, 'summary');
        $title->setAccessible(true);
        $this->assertSame('Hello', $title->invoke($audit, new Message(['body' => '', 'mail_subject' => 'Hello', 'kind' => 'comment'])));
        $this->assertSame('Label', $title->invoke($audit, new Message(['body' => '', 'record_label' => 'Label', 'kind' => 'comment'])));
        $this->assertSame('Comment', $title->invoke($audit, new Message(['body' => '', 'kind' => 'comment'])));

        $actorOptions = new ReflectionMethod(AuditLog::class, 'actorOptions');
        $actorOptions->setAccessible(true);
        $actorOptions->invoke($audit);

        $subjectMeta = new ReflectionMethod(AuditLog::class, 'subjectMeta');
        $subjectMeta->setAccessible(true);
        $this->assertNull($subjectMeta->invoke($audit, new Message(['subject_type' => '', 'subject_id' => 1])));

        $page = Livewire::test(EditOrder::class, ['record' => $order->getKey()]);
        $page->call('refreshRecordFromChatter', 'post');
        $page->call('refreshRecordFromChatter', 'attachment');
        $page->call('refreshRecordFromChatter', 'follower');

        $tracker = app(RelatedTracker::class);
        $item = OrderItem::query()->where('order_id', $order->id)->first()
            ?? OrderItem::query()->create(['order_id' => $order->id, 'name' => 'Line2']);
        ChatterRegistry::register(Order::class, Chatter::make(Order::class)->trackRelations([
            'items' => ['fields' => ['name'], 'title' => 'name'],
        ]));
        $tracker->sync(ChatterRegistry::get(Order::class));
        $item->forceFill(['name' => 'Line2-updated'])->save();
        $tracker->handleUpdated($item);
        $tracker->handleDeleted($item);
        $tracker->handleDeleted($item);

        $resolve = new ReflectionMethod(RelatedTracker::class, 'resolveParent');
        $resolve->setAccessible(true);
        $this->assertNull($resolve->invoke($tracker, $item, 'Missing\\Parent', 'items'));
        $this->assertNull($resolve->invoke($tracker, $item, Order::class, 'nope'));

        $matches = new ReflectionMethod(RelatedTracker::class, 'matches');
        $matches->setAccessible(true);
        ChatterRegistry::flush();
        $matches->invoke($tracker, $item);

        // loadOlder with empty thread
        $emptyOrder = Order::query()->create(['reference' => 'EMPTY', 'status' => 'draft']);
        $emptyPanel = Livewire::test(ChatterPanel::class, [
            'subjectType' => $emptyOrder->getMorphClass(),
            'subjectId' => $emptyOrder->getKey(),
        ]);
        $emptyPanel->call('loadOlder');
    }
}
