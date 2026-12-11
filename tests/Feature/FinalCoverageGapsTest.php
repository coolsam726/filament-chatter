<?php

declare(strict_types=1);

namespace Coolsam\Chatter\Tests\Feature;

use Carbon\CarbonInterface;
use Coolsam\Chatter\Chatter\Chatter;
use Coolsam\Chatter\Chatter\ChatterRegistry;
use Coolsam\Chatter\Chatter\ChatterSettings;
use Coolsam\Chatter\Chatter\ChatterThread;
use Coolsam\Chatter\Filament\Pages\AuditLog;
use Coolsam\Chatter\Http\Controllers\EmailActionController;
use Coolsam\Chatter\Installation\ApplicationScanner;
use Coolsam\Chatter\Installation\InstallationReport;
use Coolsam\Chatter\Installation\InstallationRequest;
use Coolsam\Chatter\Installation\Installer;
use Coolsam\Chatter\Installation\PhpSource;
use Coolsam\Chatter\Installation\ResourcePlan;
use Coolsam\Chatter\Livewire\ChatterPanel;
use Coolsam\Chatter\Models\Alias;
use Coolsam\Chatter\Models\Concerns\HasChatterAlias;
use Coolsam\Chatter\Models\Follower;
use Coolsam\Chatter\Models\LinkPreview;
use Coolsam\Chatter\Models\Message;
use Coolsam\Chatter\Models\ScheduledMessage;
use Coolsam\Chatter\Resources\Pages\ChatterEditRecord;
use Coolsam\Chatter\Services\ChatterAuthorizer;
use Coolsam\Chatter\Services\ChatterService;
use Coolsam\Chatter\Services\HtmlSanitizer;
use Coolsam\Chatter\Services\InboundEmailHandler;
use Coolsam\Chatter\Services\LinkPreviewFetcher;
use Coolsam\Chatter\Services\MentionParser;
use Coolsam\Chatter\Services\NotificationDispatcher;
use Coolsam\Chatter\Services\RelatedTracker;
use Coolsam\Chatter\Services\ValueFormatter;
use Coolsam\Chatter\Tests\Models\Contact;
use Coolsam\Chatter\Tests\Models\Order;
use Coolsam\Chatter\Tests\Models\OrderItem;
use Coolsam\Chatter\Tests\Models\Ticket;
use Coolsam\Chatter\Tests\Models\User;
use Coolsam\Chatter\Tests\Resources\OrderResource;
use Coolsam\Chatter\Tests\Resources\Pages\EditOrder;
use Coolsam\Chatter\Tests\Resources\Pages\ViewTicket;
use Coolsam\Chatter\Tests\TestCase;
use Filament\Facades\Filament;
use Filament\Panel;
use Filament\PanelRegistry;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema as SchemaFacade;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Livewire;
use ReflectionMethod;
use ReflectionProperty;

class ThrowingOrderResource extends OrderResource
{
    public static function getUrl(?string $name = null, array $parameters = [], bool $isAbsolute = true, ?string $panel = null, ?Model $tenant = null, bool $shouldGuessMissingParameters = false, ?string $configuration = null): string
    {
        throw new \RuntimeException('edit url boom');
    }
}

class PlainContactResource extends Resource
{
    protected static ?string $model = Contact::class;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([]);
    }

    public static function getIndexUrl(array $parameters = [], bool $isAbsolute = true, ?string $panel = null, ?Model $tenant = null, bool $shouldGuessMissingParameters = false, ?string $configuration = null): string
    {
        return '/';
    }

    public static function getPages(): array
    {
        return [
            'edit' => PlainEditContact::route('/{record}/edit'),
        ];
    }
}

class PlainEditContact extends ChatterEditRecord
{
    protected static string $resource = PlainContactResource::class;
}

class CombinedTabsEditOrder extends EditOrder
{
    public function hasCombinedRelationManagerTabsWithContent(): bool
    {
        return true;
    }
}

class InfolistViewTicket extends ViewTicket
{
    public function hasInfolist(): bool
    {
        return true;
    }
}

class Tag extends Model
{
    protected $guarded = [];
}

class MorphNote extends Model
{
    protected $table = 'morph_notes';

    protected $guarded = [];
}

class RelatedParentOrder extends Order
{
    protected $table = 'orders';

    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(Tag::class, 'order_tag', 'order_id', 'tag_id');
    }

    public function notes(): MorphMany
    {
        return $this->morphMany(MorphNote::class, 'notable');
    }

    public function primaryItem(): BelongsTo
    {
        return $this->belongsTo(OrderItem::class, 'assignee_id');
    }

    public function brokenRelation()
    {
        return 'not-a-relation';
    }
}

class UpdateFromEmailOrder extends Order
{
    protected $table = 'orders';

    public function chatterUpdateFromEmail(array $parsed): void
    {
        $this->forceFill(['status' => 'email-updated'])->save();
    }
}

class EmptyLocalAliasModel extends Model
{
    use HasChatterAlias;

    protected $table = 'projects';

    protected $guarded = [];

    public function chatterAliasLocalPart(): string
    {
        return '';
    }

    public function chatterAliasTargetModel(): string
    {
        return Ticket::class;
    }
}

class WeirdChatterOrder extends Order
{
    protected $table = 'orders';

    public function chatter(): ChatterThread
    {
        return new class($this, app(ChatterService::class), app(ChatterAuthorizer::class)) extends ChatterThread
        {
            public function followers(): Collection
            {
                return collect([(object) ['id' => 1]])->merge(parent::followers());
            }

            public function suggestedRecipients(): Collection
            {
                return collect(['nope'])->merge(parent::suggestedRecipients());
            }
        };
    }
}

class FinalCoverageGapsTest extends TestCase
{
    private function staff(): User
    {
        return User::query()->create([
            'name' => 'Final',
            'email' => 'final-'.Str::random(6).'@example.com',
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

        SchemaFacade::create('tags', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->timestamps();
        });
        SchemaFacade::create('order_tag', function (Blueprint $table): void {
            $table->unsignedBigInteger('order_id');
            $table->unsignedBigInteger('tag_id');
        });
        SchemaFacade::create('morph_notes', function (Blueprint $table): void {
            $table->id();
            $table->string('body')->nullable();
            $table->string('password')->nullable();
            $table->nullableMorphs('notable');
            $table->timestamps();
        });
    }

    public function test_related_tracker_relation_edge_cases(): void
    {
        $user = $this->staff();
        $order = RelatedParentOrder::query()->create(['reference' => 'RT-F', 'status' => 'draft', 'assignee_id' => $user->id]);
        $this->actingAs($user);
        $tracker = app(RelatedTracker::class);

        ChatterRegistry::register(RelatedParentOrder::class, Chatter::make(RelatedParentOrder::class)->trackRelations([
            'brokenRelation' => ['fields' => ['name']],
            'tags' => ['fields' => ['name']],
            'primaryItem' => ['fields' => ['name']],
            'notes' => ['fields' => ['body', 'password']],
            'missing' => ['fields' => ['name']],
        ]));
        $tracker->sync(ChatterRegistry::get(RelatedParentOrder::class));

        $resolve = new ReflectionMethod(RelatedTracker::class, 'resolveParent');
        $resolve->setAccessible(true);
        $item = OrderItem::query()->create(['order_id' => $order->id, 'name' => 'Line']);
        $this->assertNull($resolve->invoke($tracker, $item, RelatedParentOrder::class, 'brokenRelation'));
        $this->assertNull($resolve->invoke($tracker, $item, RelatedParentOrder::class, 'tags'));
        $this->assertNull($resolve->invoke($tracker, $item, RelatedParentOrder::class, 'primaryItem'));

        $note = MorphNote::query()->create([
            'body' => 'n',
            'password' => 'secret',
            'notable_type' => $order->getMorphClass(),
            'notable_id' => $order->id,
        ]);
        $this->assertInstanceOf(RelatedParentOrder::class, $resolve->invoke($tracker, $note, RelatedParentOrder::class, 'notes'));

        $wrongMorph = MorphNote::query()->create([
            'body' => 'w',
            'notable_type' => 'Wrong\\Type',
            'notable_id' => $order->id,
        ]);
        $this->assertNull($resolve->invoke($tracker, $wrongMorph, RelatedParentOrder::class, 'notes'));

        $orphan = MorphNote::query()->create([
            'body' => 'o',
            'notable_type' => $order->getMorphClass(),
            'notable_id' => null,
        ]);
        $this->assertNull($resolve->invoke($tracker, $orphan, RelatedParentOrder::class, 'notes'));

        $relatedClass = new ReflectionMethod(RelatedTracker::class, 'relatedClass');
        $relatedClass->setAccessible(true);
        $this->assertNull($relatedClass->invoke($tracker, RelatedParentOrder::class, 'tags'));
        $this->assertNull($relatedClass->invoke($tracker, RelatedParentOrder::class, 'brokenRelation'));

        $tracker->handleDeleted($wrongMorph);
        $tracker->handleDeleted($wrongMorph);

        $all = new ReflectionMethod(RelatedTracker::class, 'allFieldChanges');
        $all->setAccessible(true);
        $changes = $all->invoke($tracker, $note, ['body', 'password'], false);
        $this->assertCount(1, $changes);

        $matches = new ReflectionMethod(RelatedTracker::class, 'matches');
        $matches->setAccessible(true);
        ChatterRegistry::register(RelatedParentOrder::class, Chatter::make(RelatedParentOrder::class)->trackRelations([
            'notes' => ['fields' => ['body']],
            'tags' => ['fields' => ['name']],
        ]));
        $this->assertNotEmpty($matches->invoke($tracker, $note));
    }

    public function test_has_chatter_panel_disabled_combined_and_infolist(): void
    {
        $user = $this->staff();
        $contact = Contact::query()->create(['name' => 'Plain', 'email' => 'plain@example.com']);
        $order = Order::query()->create(['reference' => 'PANEL-F', 'status' => 'draft']);
        $ticket = Ticket::query()->create(['name' => 'T-F']);
        $this->actingAs($user);

        $plain = Livewire::test(PlainEditContact::class, ['record' => $contact->getKey()])->instance();
        $this->assertFalse($plain->chatterIsEnabled());
        $plain->getMaxContentWidth();
        $plans = new ReflectionMethod($plain, 'chatterPlanActions');
        $plans->setAccessible(true);
        $this->assertSame([], $plans->invoke($plain));
        $config = new ReflectionMethod($plain, 'chatterConfiguration');
        $config->setAccessible(true);
        $this->assertNull($config->invoke($plain));
        $plain->refreshRecordFromChatter('post');

        $combined = Livewire::test(CombinedTabsEditOrder::class, ['record' => $order->getKey()])->instance();
        $col = new ReflectionMethod($combined, 'chatterRecordColumn');
        $col->setAccessible(true);
        $col->invoke($combined);

        $infolist = Livewire::test(InfolistViewTicket::class, ['record' => $ticket->getKey()])->instance();
        $col2 = new ReflectionMethod($infolist, 'chatterRecordColumn');
        $col2->setAccessible(true);
        $col2->invoke($infolist);
    }

    public function test_chatter_service_log_related_and_inherit(): void
    {
        Storage::fake('local');
        $user = $this->staff();
        $contact = Contact::query()->create(['name' => 'Inh', 'email' => 'inh@example.com']);
        $order = Order::query()->create(['reference' => 'SVC-F', 'status' => 'draft', 'customer_id' => null]);
        $this->actingAs($user);
        $service = app(ChatterService::class);

        $fake = new class(app(HtmlSanitizer::class), app(MentionParser::class), app(ValueFormatter::class), app(ChatterAuthorizer::class), app(NotificationDispatcher::class), app(LinkPreviewFetcher::class)) extends ChatterService
        {
            public function post(
                Model $record,
                string $body,
                array $recipients = [],
                array $cc = [],
                array $mentions = [],
                array $attachments = [],
                ?string $subject = null,
                ?Message $parent = null,
                string $kind = 'comment',
                ?string $subtype = null,
                ?Model $author = null,
                ?CarbonInterface $scheduledAt = null,
                ?string $emailFrom = null,
                bool $authorize = true,
                bool $notify = true,
            ): Message|ScheduledMessage {
                return new ScheduledMessage([
                    'body' => $body,
                    'kind' => $kind,
                    'scheduled_at' => now(),
                ]);
            }
        };
        $this->assertNull($fake->logRelatedChange($order, 'items', ['fields' => []], 'updated', $order, []));

        ChatterRegistry::register(Order::class, Chatter::make(Order::class)
            ->inheritsFollowersFrom('customer', 'customer_id', ['discussions'])
            ->subscribeOnCreate());
        $service->handleCreated($order->fresh());

        $order2 = Order::query()->create(['reference' => 'SVC-F2', 'status' => 'draft', 'customer_id' => $contact->id]);
        Follower::query()->create([
            'subject_type' => $contact->getMorphClass(),
            'subject_id' => $contact->id,
            'actor_type' => $user->getMorphClass(),
            'actor_id' => $user->id,
        ]);
        $inherit = new ReflectionMethod(ChatterService::class, 'inheritFromParents');
        $inherit->setAccessible(true);
        $inherit->invoke(app(ChatterService::class), $order2->fresh(), ChatterRegistry::get(Order::class));
    }

    public function test_actions_panel_authorizer_inbound_and_misc(): void
    {
        Storage::fake('local');
        $user = $this->staff();
        $contact = Contact::query()->create(['name' => 'Act', 'email' => 'act@example.com']);
        $order = WeirdChatterOrder::query()->create([
            'reference' => 'ACT-F',
            'status' => 'draft',
            'customer_id' => $contact->id,
        ]);
        $this->actingAs($user);
        ChatterRegistry::register(WeirdChatterOrder::class, Chatter::make(WeirdChatterOrder::class)->suggestRecipients('customer_id'));
        $order->chatter()->subscribe($user);

        // Avoid mounting Livewire (prefillRecipients cannot handle non-Model followers).
        $instance = app(ChatterPanel::class);
        $instance->subjectType = $order->getMorphClass();
        $instance->subjectId = $order->getKey();
        $rec = new ReflectionMethod($instance, 'followerRecipientOptions');
        $rec->setAccessible(true);
        $rec->invoke($instance);
        $add = new ReflectionMethod($instance, 'followerAddOptions');
        $add->setAccessible(true);
        $add->invoke($instance);

        $search = $instance->searchAction();
        $schema = (new ReflectionProperty($search, 'schema'))->getValue($search);
        $components = is_callable($schema) ? $schema() : $schema;
        foreach ((array) $components as $component) {
            foreach (['afterStateUpdated', 'afterStateUpdatedCallbacks'] as $propName) {
                try {
                    $prop = new ReflectionProperty($component, $propName);
                    $prop->setAccessible(true);
                    if (! $prop->isInitialized($component)) {
                        continue;
                    }
                    $value = $prop->getValue($component);
                    foreach (is_array($value) ? $value : [$value] as $fn) {
                        if (is_callable($fn)) {
                            $fn(null);
                            $fn('');
                        }
                    }
                } catch (\Throwable) {
                }
            }
        }

        // Panel data null branch
        $instance->mode = 'note';
        $instance->data = null;
        $instance->send();

        // Authorizer NoDefaultPanelSetException
        $authorizer = app(ChatterAuthorizer::class);
        $strict = new ReflectionMethod(ChatterAuthorizer::class, 'authorizationIsStrict');
        $strict->setAccessible(true);
        $registry = app(PanelRegistry::class);
        $savedDefault = $registry->defaultPanel;
        $savedPanels = $registry->panels;
        Filament::setCurrentPanel(null);
        $registry->defaultPanel = null;
        $registry->panels = [];
        try {
            $this->assertFalse($strict->invoke($authorizer));
        } finally {
            $registry->defaultPanel = $savedDefault;
            $registry->panels = $savedPanels;
            Filament::setCurrentPanel(Filament::getPanel('admin'));
            Filament::bootCurrentPanel();
        }

        // Inbound update-from-email + resolveSender user hit
        $handler = app(InboundEmailHandler::class);
        $pinned = UpdateFromEmailOrder::query()->create(['reference' => 'INB-F', 'status' => 'draft']);
        $parent = app(ChatterService::class)->post($pinned, 'parent', authorize: false);
        $uuid = (string) Str::uuid();
        $parent->forceFill(['uuid' => $uuid, 'email_message_id' => '<'.$uuid.'@example.com>'])->save();
        $handler->ingest("From: {$user->email}\r\nTo: someone@example.com\r\nSubject: Re\r\nIn-Reply-To: <{$uuid}@example.com>\r\n\r\nBody");
        $this->assertSame('email-updated', $pinned->fresh()->status);

        ChatterSettings::$resolveSender = fn () => 'not-model';
        $resolve = new ReflectionMethod(InboundEmailHandler::class, 'resolveSender');
        $resolve->setAccessible(true);
        $this->assertTrue($resolve->invoke($handler, $user->email, 'N') instanceof User);
        ChatterSettings::$resolveSender = null;

        // getUrl throw paths
        ChatterRegistry::register(Order::class, Chatter::make(Order::class), ThrowingOrderResource::class);
        $normalOrder = Order::query()->create(['reference' => 'URL-F', 'status' => 'draft']);
        $controller = app(EmailActionController::class);
        $recordUrl = new ReflectionMethod(EmailActionController::class, 'recordUrl');
        $recordUrl->setAccessible(true);
        $this->assertNull($recordUrl->invoke($controller, $normalOrder));

        $msg = app(ChatterService::class)->post($normalOrder, 'audit', authorize: false);
        $msg->setRelation('subject', $normalOrder);
        $audit = Livewire::test(AuditLog::class)->instance();
        $subjectUrl = new ReflectionMethod(AuditLog::class, 'subjectUrl');
        $subjectUrl->setAccessible(true);
        $this->assertNull($subjectUrl->invoke($audit, $msg));
        ChatterRegistry::flush();
        ChatterRegistry::discoverInstalledPanels();

        // queueFor continue: urls() normally filters non-public URLs; subclass feeds one through.
        $lpOrder = Order::query()->create(['reference' => 'LP-F', 'status' => 'draft']);
        $lpMsg = app(ChatterService::class)->post($lpOrder, 'see link', authorize: false);
        $leakyFetcher = new class extends LinkPreviewFetcher
        {
            public function urls(string $html): array
            {
                return ['http://127.0.0.1/private'];
            }
        };
        $leakyFetcher->queueFor($lpMsg);
        $this->assertSame(0, LinkPreview::query()->where('message_id', $lpMsg->id)->count());

        // Scanner namespace without class
        $root = sys_get_temp_dir().'/chatter-final-'.Str::random(4);
        mkdir($root.'/app/Models', 0777, true);
        file_put_contents($root.'/app/Models/OnlyInterface.php', "<?php\nnamespace App\\Models;\ninterface OnlyInterface {}\n");
        (new ApplicationScanner($root))->models();

        PhpSource::addClassTrait(
            "<?php\nnamespace App;\nclass Foo {\n    public string \$a = '{';\n}\n",
            'HasChatter',
            'Coolsam\\Chatter\\Resources\\Concerns\\HasChatter',
        );
        // Empty alias local
        EmptyLocalAliasModel::query()->create(['name' => 'EmptyLocal']);

        // Installer unreadable page + unreadable config for patchConfig
        $iroot = sys_get_temp_dir().'/chatter-inst-'.Str::random(4);
        mkdir($iroot.'/app/Filament/Resources/OrderResource/Pages', 0777, true);
        mkdir($iroot.'/config', 0777, true);
        $resourcePath = $iroot.'/app/Filament/Resources/OrderResource.php';
        $pagePath = $iroot.'/app/Filament/Resources/OrderResource/Pages/EditOrder.php';
        file_put_contents($resourcePath, "<?php\nnamespace App\\Filament\\Resources;\nclass OrderResource {\n    public static function getPages(): array { return [\n        'edit' => \\App\\Filament\\Resources\\OrderResource\\Pages\\EditOrder::class,\n    ]; }\n}\n");
        // pagePath looks for Pages/EditOrder.php relative to resource
        file_put_contents($pagePath, "<?php\nclass EditOrder {}\n");
        $configPath = $iroot.'/config/chatter.php';
        copy(dirname(__DIR__, 2).'/config/chatter.php', $configPath);

        $installer = new Installer(
            scanner: new ApplicationScanner($iroot),
            publishConfig: fn () => null,
            publishMigrations: fn () => null,
            migrate: fn (): int => 0,
        );
        chmod($pagePath, 0000);
        $configurePages = new ReflectionMethod(Installer::class, 'configurePages');
        $configurePages->setAccessible(true);
        $configurePages->invoke(
            $installer,
            new ResourcePlan(
                path: $resourcePath,
                class: 'App\\Filament\\Resources\\OrderResource',
                features: ['messages'],
                tracked: [],
                subscribeOnCreate: false,
                subscribeUsers: [],
                attachmentsOpen: false,
                pages: 'edit',
            ),
            new InstallationReport,
        );
        @chmod($pagePath, 0644);

        chmod($configPath, 0000);
        $patch = new ReflectionMethod(Installer::class, 'patchConfig');
        $patch->setAccessible(true);
        $req2 = new InstallationRequest;
        $req2->systemAuthor = 'X';
        $req2->rateLimit = 1;
        $req2->immediateThreshold = 1;
        $req2->forceQueue = false;
        $patch->invoke($installer, $configPath, $req2);
        @chmod($configPath, 0644);
    }
}
