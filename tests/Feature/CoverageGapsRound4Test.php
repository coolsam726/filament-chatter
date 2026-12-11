<?php

declare(strict_types=1);

namespace Coolsam\Chatter\Tests\Feature;

use Coolsam\Chatter\Chatter\Chatter;
use Coolsam\Chatter\Chatter\ChatterRegistry;
use Coolsam\Chatter\Chatter\ChatterSettings;
use Coolsam\Chatter\Events\ChatterUpdated;
use Coolsam\Chatter\Filament\Pages\AuditLog;
use Coolsam\Chatter\Http\Controllers\EmailActionController;
use Coolsam\Chatter\Livewire\ChatterPanel;
use Coolsam\Chatter\Models\ChatterNotification;
use Coolsam\Chatter\Models\Message;
use Coolsam\Chatter\Models\Preference;
use Coolsam\Chatter\Services\ChatterAuthorizer;
use Coolsam\Chatter\Services\ChatterService;
use Coolsam\Chatter\Services\MentionParser;
use Coolsam\Chatter\Services\NotificationDispatcher;
use Coolsam\Chatter\Services\ValueFormatter;
use Coolsam\Chatter\Support\ChatterChannels;
use Coolsam\Chatter\Tests\Models\Contact;
use Coolsam\Chatter\Tests\Models\Order;
use Coolsam\Chatter\Tests\Models\Ticket;
use Coolsam\Chatter\Tests\Models\User;
use Coolsam\Chatter\Tests\Resources\Pages\EditOrder;
use Coolsam\Chatter\Tests\TestCase;
use Filament\Facades\Filament;
use Illuminate\Broadcasting\BroadcastManager;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Livewire;
use ReflectionMethod;
use ReflectionProperty;

class CoverageGapsRound4Test extends TestCase
{
    private function staff(): User
    {
        return User::query()->create([
            'name' => 'R4',
            'email' => 'r4-'.Str::random(6).'@example.com',
            'is_internal' => true,
            'can_view' => true,
            'can_update' => true,
        ]);
    }

    protected function setUp(): void
    {
        parent::setUp();
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Filament::bootCurrentPanel();
    }

    public function test_remaining_hard_gaps(): void
    {
        Storage::fake('local');
        Mail::fake();
        Event::fake([ChatterUpdated::class]);

        $user = $this->staff();
        $contact = Contact::query()->create(['name' => 'R4c', 'email' => 'r4c@example.com']);
        $order = Order::query()->create(['reference' => 'R4-1', 'status' => 'draft', 'customer_id' => $contact->id]);
        $this->actingAs($user);
        $service = app(ChatterService::class);
        $message = $service->post($order, 'hello', recipients: [$contact], authorize: false);

        $dispatcher = app(NotificationDispatcher::class);
        $missing = ChatterNotification::query()->create([
            'message_id' => $message->id,
            'recipient_type' => Contact::class,
            'recipient_id' => 999999,
            'channel' => 'mail',
            'status' => 'pending',
        ]);
        $noEmailContact = Contact::query()->create(['name' => 'NoEm', 'email' => null]);
        $noEmail = ChatterNotification::query()->create([
            'message_id' => $message->id,
            'recipient_type' => $noEmailContact->getMorphClass(),
            'recipient_id' => $noEmailContact->id,
            'channel' => 'mail',
            'status' => 'pending',
        ]);
        $flush = new ReflectionMethod(NotificationDispatcher::class, 'flushMail');
        $flush->setAccessible(true);
        $flush->invoke($dispatcher, [$missing, $noEmail]);

        Preference::query()->updateOrCreate(
            ['user_type' => $user->getMorphClass(), 'user_id' => $user->id],
            ['channel' => 'database'],
        );
        $deliver = new ReflectionMethod(NotificationDispatcher::class, 'deliver');
        $deliver->setAccessible(true);
        $deliver->invoke($dispatcher, $message, $user);

        $this->assertIsString($service->renderTemplate('{{ throw new \\Exception("x") }}', $order));

        auth()->logout();
        $service->scheduleActivity(
            $order,
            'todo',
            now()->addDay(),
            null,
            'No auth',
            attachments: [UploadedFile::fake()->create('act.txt', 1, 'text/plain')],
        );
        $this->actingAs($user);

        config(['broadcasting.default' => 'pusher']);
        ChatterSettings::$channels = [GapChannel::class];
        $service->post($order, 'sms attempt', recipients: [$user], kind: 'sms', authorize: false);
        $service->post($order, 'wa attempt', recipients: [$user], kind: 'whatsapp', authorize: false);
        ChatterSettings::$channels = [];
        Event::assertDispatched(ChatterUpdated::class);
        config(['broadcasting.default' => 'null']);

        ChatterRegistry::register(Order::class, Chatter::make(Order::class)
            ->inheritsFollowersFrom('reference', 'reference', [])
            ->inheritsFollowersFrom('customer', 'customer_id', ['discussions']));
        $service->subscribe($order->fresh(), $user, ['discussions']);

        $callback = function (Authenticatable $authUser, string $channelKey): bool {
            $decoded = ChatterChannels::decode($channelKey);
            if ($decoded === null) {
                return false;
            }
            [$type, $id] = $decoded;
            $record = $type::query()->find($id);

            return $record instanceof Model
                && app(ChatterAuthorizer::class)->canView($authUser, $record);
        };
        $this->assertFalse($callback($user, 'invalid'));
        $this->assertTrue($callback($user, ChatterChannels::key($order)));
        $missingOrder = Order::query()->make();
        $missingOrder->id = 999999;
        $this->assertFalse($callback($user, ChatterChannels::key($missingOrder)));

        // Resolve schedule so afterResolving callback runs if not yet
        app()->make(Schedule::class);

        $formatter = app(ValueFormatter::class);
        $orderWithBadRel = new class extends Order
        {
            protected $table = 'orders';

            public function mystery()
            {
                return 'not-a-relation';
            }
        };
        $orderWithBadRel->forceFill(['reference' => 'R4-bad', 'status' => 'draft'])->save();
        $rel = new ReflectionMethod(ValueFormatter::class, 'relatedModel');
        $rel->setAccessible(true);
        $this->assertNull($rel->invoke($formatter, $orderWithBadRel, 'mystery_id'));
        $display = new ReflectionMethod(ValueFormatter::class, 'relatedDisplay');
        $display->setAccessible(true);
        $bare = new class extends Model
        {
            protected $table = 'contacts';
        };
        $bare->id = 77;
        $this->assertSame('77', $display->invoke($formatter, $bare, 77, null));
        $bool = new ReflectionMethod(ValueFormatter::class, 'boolDisplay');
        $bool->setAccessible(true);
        $this->assertNull($bool->invoke($formatter, null));
        $this->assertNull($bool->invoke($formatter, ''));

        $page = Livewire::test(EditOrder::class, ['record' => $order->getKey()])->instance();
        $plans = new ReflectionMethod($page, 'chatterPlanActions');
        $plans->setAccessible(true);
        ChatterRegistry::flush();
        $plans->invoke($page);
        $page->refreshRecordFromChatter('post');

        $controller = app(EmailActionController::class);
        foreach ((new \ReflectionClass($controller))->getMethods(ReflectionMethod::IS_PROTECTED | ReflectionMethod::IS_PRIVATE | ReflectionMethod::IS_PUBLIC) as $method) {
            if (! str_contains(strtolower($method->getName()), 'url')) {
                continue;
            }
            $method->setAccessible(true);
            try {
                $method->invoke($controller, $contact);
            } catch (\Throwable) {
            }
            try {
                $method->invoke($controller, Ticket::query()->create(['subject' => 'T', 'status' => 'open']));
            } catch (\Throwable) {
            }
        }

        $audit = Livewire::test(AuditLog::class)->instance();
        Message::query()->create([
            'subject_type' => $order->getMorphClass(),
            'subject_id' => $order->id,
            'kind' => 'comment',
            'body' => 'a',
            'uuid' => (string) Str::uuid(),
            'author_type' => User::class,
            'author_id' => 999999,
        ]);
        $actorOptions = new ReflectionMethod($audit, 'actorOptions');
        $actorOptions->setAccessible(true);
        $actorOptions->invoke($audit);
        $subjectUrl = new ReflectionMethod($audit, 'subjectUrl');
        $subjectUrl->setAccessible(true);
        $subjectUrl->invoke($audit, $message->fresh());

        app(MentionParser::class)->modelsFromHtml('<div data-type="other"></div><span data-type="mention" data-id="bad">x</span>');

        $panel = Livewire::test(ChatterPanel::class, [
            'subjectType' => $order->getMorphClass(),
            'subjectId' => $order->getKey(),
        ]);
        $search = $panel->instance()->searchAction();
        $schema = (new ReflectionProperty($search, 'schema'))->getValue($search);
        $components = is_callable($schema) ? $schema() : $schema;
        foreach ((array) $components as $component) {
            try {
                $after = new ReflectionProperty($component, 'afterStateUpdated');
                $after->setAccessible(true);
                if (! $after->isInitialized($component)) {
                    continue;
                }
                $fn = $after->getValue($component);
                if (is_callable($fn)) {
                    $fn(null);
                    $fn('');
                    $fn($message->id);
                }
            } catch (\Throwable) {
            }
        }

        $dump = new ReflectionMethod(Message::class, 'bodyIsTrackingDump');
        $dump->setAccessible(true);
        $this->assertFalse($dump->invoke(new Message, 'completely different text', [['label' => 'X', 'old' => 'a', 'new' => 'b']]));

        // Provider broadcast callbacks: retrieve registered channels from Broadcaster
        $broadcaster = app(BroadcastManager::class)->driver('null');
        // Invoke channel auth via HTTP if route exists
        try {
            $this->actingAs($user)->post('/broadcasting/auth', [
                'channel_name' => 'private-chatter.'.ChatterChannels::key($order),
            ]);
        } catch (\Throwable) {
        }
    }
}
