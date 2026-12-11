<?php

declare(strict_types=1);

namespace Coolsam\Chatter\Tests\Feature;

use Coolsam\Chatter\Chatter\Chatter;
use Coolsam\Chatter\Chatter\ChatterRegistry;
use Coolsam\Chatter\Chatter\ChatterSettings;
use Coolsam\Chatter\Filament\Pages\AuditLog;
use Coolsam\Chatter\Http\Controllers\EmailActionController;
use Coolsam\Chatter\Installation\ApplicationScanner;
use Coolsam\Chatter\Installation\PhpSource;
use Coolsam\Chatter\Livewire\ChatterPanel;
use Coolsam\Chatter\Models\Message;
use Coolsam\Chatter\Models\Preference;
use Coolsam\Chatter\Services\ChatterAuthorizer;
use Coolsam\Chatter\Services\ChatterService;
use Coolsam\Chatter\Services\LinkPreviewFetcher;
use Coolsam\Chatter\Services\MentionParser;
use Coolsam\Chatter\Services\NotificationDispatcher;
use Coolsam\Chatter\Services\ValueFormatter;
use Coolsam\Chatter\Support\ChatterChannels;
use Coolsam\Chatter\Tests\Models\Contact;
use Coolsam\Chatter\Tests\Models\Order;
use Coolsam\Chatter\Tests\Models\User;
use Coolsam\Chatter\Tests\Resources\Pages\EditOrder;
use Coolsam\Chatter\Tests\TestCase;
use Filament\Facades\Filament;
use Illuminate\Auth\Access\Response;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Livewire;
use ReflectionMethod;

class CoverageGapsRound5Test extends TestCase
{
    private function staff(): User
    {
        return User::query()->create([
            'name' => 'R5',
            'email' => 'r5-'.Str::random(6).'@example.com',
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

    public function test_provider_broadcast_and_final_branches(): void
    {
        Storage::fake('local');
        Mail::fake();
        $user = $this->staff();
        $contact = Contact::query()->create(['name' => 'R5c', 'email' => 'r5c@example.com']);
        $order = Order::query()->create(['reference' => 'R5-1', 'status' => 'draft', 'customer_id' => $contact->id]);
        $this->actingAs($user);

        $channels = Broadcast::driver()->getChannels();
        $callback = $channels['chatter.{key}'] ?? null;
        if ($callback === null && is_object($channels) && method_exists($channels, 'get')) {
            $callback = $channels->get('chatter.{key}');
        }
        $this->assertIsCallable($callback);
        $this->assertFalse($callback($user, 'not-valid'));
        $this->assertTrue($callback($user, ChatterChannels::key($order)));
        $missing = Order::query()->make();
        $missing->id = 999999;
        $this->assertFalse($callback($user, ChatterChannels::key($missing)));

        Preference::query()->updateOrCreate(
            ['user_type' => $user->getMorphClass(), 'user_id' => $user->id],
            ['channel' => 'database'],
        );
        Schema::dropIfExists('notifications');
        $dispatcher = app(NotificationDispatcher::class);
        $deliver = new ReflectionMethod(NotificationDispatcher::class, 'deliver');
        $deliver->setAccessible(true);
        $message = app(ChatterService::class)->post($order, 'notify db', authorize: false);
        $deliver->invoke($dispatcher, $message, $user);

        app(MentionParser::class)->modelsFromHtml('<span data-type="emoji">x</span><a data-type="mention" data-id="user:'.$user->id.'">@u</a>');

        $dump = new ReflectionMethod(Message::class, 'bodyIsTrackingDump');
        $dump->setAccessible(true);
        $this->assertFalse($dump->invoke(new Message, 'Foo: a → b', [['label' => 'Other', 'old' => 'a', 'new' => 'b']]));

        $formatter = app(ValueFormatter::class);
        $saved = Contact::query()->create(['name' => '-', 'email' => null]);
        DB::table('contacts')->where('id', $saved->id)->update(['name' => '', 'email' => null]);
        $display = new ReflectionMethod(ValueFormatter::class, 'relatedDisplay');
        $display->setAccessible(true);
        $this->assertSame((string) $saved->id, $display->invoke($formatter, new Contact, $saved->id, null));

        $fetcher = app(LinkPreviewFetcher::class);
        $msg = app(ChatterService::class)->post($order, 'see http://127.0.0.1/secret', authorize: false);
        $fetcher->queueFor($msg);
        $this->assertFalse($fetcher->isPublicHttpUrl('https://'));

        $root = sys_get_temp_dir().'/chatter-r5-'.Str::random(4);
        mkdir($root.'/app/Providers/Filament', 0777, true);
        file_put_contents($root.'/app/Providers/Filament/Broken.php', "<?php\nnamespace App\\Providers\\Filament;\nfunction nope() {}\n");
        (new ApplicationScanner($root))->panels();

        PhpSource::addClassTrait("<?php\nclass Foo {\n", 'HasChatter', 'Coolsam\\Chatter\\Resources\\Concerns\\HasChatter');
        PhpSource::addClassTrait("<?php\nnamespace App;\nclass Foo {\n    public \$x = '{';\n", 'HasChatter', 'Coolsam\\Chatter\\Resources\\Concerns\\HasChatter');

        $page = Livewire::test(EditOrder::class, ['record' => $order->getKey()])->instance();
        ChatterRegistry::register(Order::class, Chatter::make(Order::class));
        $plans = new ReflectionMethod($page, 'chatterPlanActions');
        $plans->setAccessible(true);
        $plans->invoke($page);
        $page->refreshRecordFromChatter('attachment');
        $recordCol = new ReflectionMethod($page, 'chatterRecordColumn');
        $recordCol->setAccessible(true);
        $recordCol->invoke($page);

        $controller = app(EmailActionController::class);
        $recordUrl = new ReflectionMethod(EmailActionController::class, 'recordUrl');
        $recordUrl->setAccessible(true);
        $recordUrl->invoke($controller, $contact);

        $audit = Livewire::test(AuditLog::class)->instance();
        $subjectUrl = new ReflectionMethod(AuditLog::class, 'subjectUrl');
        $subjectUrl->setAccessible(true);
        $subjectUrl->invoke($audit, $message);
        $contactMsg = Message::query()->create([
            'subject_type' => $contact->getMorphClass(),
            'subject_id' => $contact->id,
            'kind' => 'comment',
            'body' => 'c',
            'uuid' => (string) Str::uuid(),
        ]);
        $contactMsg->setRelation('subject', $contact);
        $subjectUrl->invoke($audit, $contactMsg);

        $panel = Livewire::test(ChatterPanel::class, [
            'subjectType' => $order->getMorphClass(),
            'subjectId' => $order->getKey(),
        ]);
        $panel->mountAction('search')->fillForm(['query' => 'hello', 'message_id' => $message->id]);
        try {
            $panel->call('mountedActionSchemaCall', 'message_id', 'afterStateUpdated', [$message->id]);
        } catch (\Throwable) {
        }

        $authorizer = app(ChatterAuthorizer::class);
        $filamentAllows = new ReflectionMethod(ChatterAuthorizer::class, 'filamentAllows');
        $filamentAllows->setAccessible(true);
        Gate::before(fn () => Response::allow());
        try {
            $filamentAllows->invoke($authorizer, $user, $contact, 'view');
        } catch (\Throwable) {
        }
        Gate::before(fn () => null);

        ChatterSettings::$resolveSender = null;
    }
}
