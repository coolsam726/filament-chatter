<?php

declare(strict_types=1);

namespace Coolsam\Chatter\Tests\Unit;

use Coolsam\Chatter\Actions\LaunchActivityPlanAction;
use Coolsam\Chatter\Chatter\Chatter;
use Coolsam\Chatter\Chatter\ChatterContext;
use Coolsam\Chatter\Chatter\ChatterSettings;
use Coolsam\Chatter\ChatterPlugin;
use Coolsam\Chatter\Events\ChatterUpdated;
use Coolsam\Chatter\Filament\Resources\ActivityTypes\ActivityTypeResource;
use Coolsam\Chatter\Filament\Resources\Aliases\AliasResource;
use Coolsam\Chatter\Filament\Resources\Blacklists\BlacklistResource;
use Coolsam\Chatter\Filament\Resources\CannedResponses\CannedResponseResource;
use Coolsam\Chatter\Filament\Resources\Templates\TemplateResource;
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
use Coolsam\Chatter\Schemas\ChatterEntry;
use Coolsam\Chatter\Services\ChatterAuthorizer;
use Coolsam\Chatter\Services\HtmlSanitizer;
use Coolsam\Chatter\Services\ValueFormatter;
use Coolsam\Chatter\Support\ActorRef;
use Coolsam\Chatter\Support\ChatterChannels;
use Coolsam\Chatter\Tables\ChatterActivityColumn;
use Coolsam\Chatter\Tables\ManageFollowersBulkAction;
use Coolsam\Chatter\Tests\Models\Contact;
use Coolsam\Chatter\Tests\Models\Order;
use Coolsam\Chatter\Tests\Models\User;
use Coolsam\Chatter\Tests\TestCase;
use Coolsam\Chatter\Widgets\ChatterActivityWidget;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Livewire\Livewire;

enum CoverageStatus: string
{
    case Open = 'open';

    public function getLabel(): string
    {
        return 'Open';
    }
}

enum CoveragePlain
{
    case Draft;
}

class CoverageHelpersTest extends TestCase
{
    private function user(array $overrides = []): User
    {
        return User::query()->create(array_merge([
            'name' => 'Staff '.Str::random(4),
            'email' => Str::random(8).'@example.com',
            'is_internal' => true,
            'can_view' => true,
            'can_update' => true,
        ], $overrides));
    }

    public function test_chatter_fluent_api_covers_remaining_helpers(): void
    {
        $chatter = Chatter::make(Order::class)
            ->trackRelations([
                'items' => 'name',
                'lines' => ['description', 'qty'],
                'parts' => [
                    'fields' => 'broken',
                    'title' => 'sku',
                    'label' => 'Part',
                ],
            ])
            ->inheritsFollowersFrom('parent', 'parent_id', ['discussions'])
            ->withoutAttachments()
            ->logCreated()
            ->reloadRecordOnAttachment()
            ->reloadRecordOnFollower()
            ->postAbility('view')
            ->templateOn('status', 'order-confirmed')
            ->activityPlan('onboarding', [
                ['type' => 'todo', 'delay' => '1 day', 'summary' => 'Call'],
                ['type' => 'email'],
            ])
            ->notificationActions([
                'internal' => [
                    ['title' => 'Open', 'url' => fn () => 'https://example.test'],
                ],
            ])
            ->primaryAttachment();

        $this->assertSame(['items', 'lines', 'parts'], array_keys($chatter->related));
        $this->assertSame(['description', 'qty'], $chatter->related['lines']['fields']);
        $this->assertSame([], $chatter->related['parts']['fields']);
        $this->assertFalse($chatter->attachments);
        $this->assertTrue($chatter->logCreated);
        $this->assertTrue($chatter->reloadOnAttachment);
        $this->assertTrue($chatter->reloadOnFollower);
        $this->assertSame('view', $chatter->postAbility);
        $this->assertSame('order-confirmed', $chatter->templatesOn['status']);
        $this->assertCount(2, $chatter->activityPlans['onboarding']);
        $this->assertTrue($chatter->primaryAttachment);
        $this->assertNotEmpty($chatter->inheritance);

        $order = Order::query()->create(['reference' => 'COV-1', 'status' => 'draft']);
        $this->assertSame('COV-1', Chatter::recordLabel($order));

        $labeled = Order::query()->create(['reference' => null, 'status' => 'named']);
        $labeled->name = 'Custom via attribute';
        $this->assertSame('Custom via attribute', Chatter::recordLabel($labeled));

        $unnamed = Order::query()->create(['reference' => null, 'status' => 'draft']);
        unset($unnamed->name);
        $this->assertStringContainsString('Order #', Chatter::recordLabel($unnamed));
    }

    public function test_value_formatter_handles_casts_relations_and_scalars(): void
    {
        $formatter = app(ValueFormatter::class);
        $contact = Contact::query()->create(['name' => 'Ada', 'email' => 'ada@example.com']);
        $order = Order::query()->create([
            'reference' => 'F-1',
            'status' => 'draft',
            'customer_id' => $contact->id,
            'total' => 12.5,
            'currency' => 'USD',
        ]);

        $config = Chatter::make(Order::class)
            ->trackMoney('total', 'currency')
            ->trackRelation('customer_id', 'name');

        $money = $formatter->format($order, $config, 'total', null, 12.5, 0);
        $this->assertSame('money', $money['value_type']);
        $this->assertNull($money['old_display']);
        $this->assertSame('12.50 USD', $money['new_display']);

        $related = $formatter->format($order, $config, 'customer_id', null, $contact->id, 1);
        $this->assertSame('Ada', $related['new_display']);
        $this->assertNull($related['old_display']);

        $missing = $formatter->format($order, $config, 'customer_id', 9999, 9999, 2);
        $this->assertSame('9999', $missing['new_display']);

        $bool = $formatter->format($order, $config, 'active', false, true, 3);
        $this->assertSame('boolean', $bool['value_type']);
        $this->assertSame('No', $bool['old_display']);
        $this->assertSame('Yes', $bool['new_display']);

        $date = $formatter->format($order, $config, 'shipped_at', null, Carbon::parse('2026-01-02 15:00:00'), 4);
        $this->assertSame('datetime', $date['value_type']);
        $this->assertNull($date['old_display']);
        $this->assertNotNull($date['new_display']);

        $number = $formatter->format($order, $config, 'qty', 1, 2.5, 5);
        $this->assertSame('number', $number['value_type']);

        $enum = $formatter->format($order, $config, 'status_enum', CoverageStatus::Open, CoveragePlain::Draft, 6);
        $this->assertSame('Open', $enum['old_display']);
        $this->assertSame('Draft', $enum['new_display']);

        $array = $formatter->format($order, $config, 'meta', ['a' => 1], ['b' => 2], 7);
        $this->assertStringContainsString('"a"', (string) $array['old_display']);

        $this->assertTrue($formatter->isSensitive('password'));
        $this->assertTrue($formatter->isSensitive('api_token'));
        $this->assertTrue($formatter->isSensitive('client_secret'));
        $this->assertFalse($formatter->isSensitive('status'));
    }

    public function test_authorizer_edge_cases_and_policy_hooks(): void
    {
        $authorizer = app(ChatterAuthorizer::class);
        $order = Order::query()->create(['reference' => 'A-1', 'status' => 'draft']);
        $user = $this->user(['is_internal' => true]);

        $this->assertFalse($authorizer->canView(null, $order));
        $this->assertFalse($authorizer->canPost(null, $order));
        $this->assertFalse($authorizer->canManageFollowers(null, $order));
        $this->assertFalse($authorizer->canMention(null, $order));
        $this->assertFalse($authorizer->isInternal(null));
        $this->assertNotNull($authorizer->configuration($order));

        ChatterSettings::$internalUsing = fn () => false;
        $this->assertFalse($authorizer->isInternal($user));
        $this->assertFalse($authorizer->canPostNote($user, $order));
        $this->assertFalse($authorizer->canViewInternal($user, $order));
        ChatterSettings::$internalUsing = null;

        $external = $this->user(['is_internal' => false]);
        $this->assertFalse($authorizer->isInternal($external));

        ChatterSettings::$canMention = fn () => false;
        $this->assertFalse($authorizer->canMention($user, $order));
        ChatterSettings::$canMention = null;

        $this->actingAs($user);
        $message = $order->chatter()->note('hello');
        $this->assertTrue($authorizer->canEditMessage($user, $message));
        $this->assertFalse($authorizer->canEditMessage(null, $message));
        $this->assertFalse($authorizer->canDeleteMessage(null, $message));

        $other = $this->user();
        $this->assertFalse($authorizer->canEditMessage($other, $message));
        $this->assertFalse($authorizer->canDeleteMessage($other, $message));

        $policy = new MessagePolicy;
        $this->assertTrue($policy->update($user, $message));
        $this->assertTrue($policy->delete($user, $message));
        $this->assertFalse($policy->updateAny($user, $message));
        $this->assertFalse($policy->deleteAny($user, $message));
        $this->assertFalse($policy->update($other, $message));
    }

    public function test_actor_ref_and_channels_helpers(): void
    {
        $user = $this->user(['name' => '', 'email' => 'solo@example.com']);
        $this->assertSame('solo@example.com', ActorRef::name($user));
        $this->assertSame('solo@example.com', ActorRef::email($user));
        $this->assertSame($user->getMorphClass().':'.$user->getKey(), ActorRef::key($user));
        $this->assertNull(ActorRef::find(null));
        $this->assertNull(ActorRef::find(['type' => 'Nope', 'id' => 1]));
        $this->assertSame([], ActorRef::manyFind([['type' => 'Nope', 'id' => 1]]));
        $this->assertSame([ActorRef::from($user)], ActorRef::many([$user]));

        $contact = Contact::query()->create(['name' => 'Pat', 'email' => 'pat@example.com']);
        $this->assertSame('Pat', ActorRef::name($contact));

        $this->assertFalse(ChatterChannels::broadcastingEnabled());
        $order = Order::query()->create(['reference' => 'CH-1', 'status' => 'draft']);
        $this->assertStringStartsWith('chatter.', ChatterChannels::name($order));
        $this->assertNull(ChatterChannels::decode('!!!'));
        $decoded = ChatterChannels::decode(ChatterChannels::key($order));
        $this->assertNotNull($decoded);
        $this->assertSame($order->getMorphClass(), $decoded[0]);
    }

    public function test_table_helpers_actions_schemas_and_resources(): void
    {
        $user = $this->user(['name' => 'Sam']);
        $this->actingAs($user);

        $column = ChatterActivityColumn::make();
        $this->assertInstanceOf(TextColumn::class, $column);

        $bulk = ManageFollowersBulkAction::make();
        $this->assertInstanceOf(BulkAction::class, $bulk);

        $order = Order::query()->create(['reference' => 'T-1', 'status' => 'draft']);
        $type = ActivityType::query()->where('key', 'call')->firstOrFail();
        Activity::query()->create([
            'subject_type' => $order->getMorphClass(),
            'subject_id' => $order->getKey(),
            'activity_type_id' => $type->id,
            'summary' => 'Follow up',
            'status' => 'open',
            'due_at' => now()->subDay(),
            'assignee_type' => $user->getMorphClass(),
            'assignee_id' => $user->getKey(),
        ]);

        $getStateUsing = (new \ReflectionProperty($column, 'getStateUsing'))->getValue($column)
            ?? null;
        // Invoke via evaluate through the configured closures when possible.
        $next = Activity::nextOpenFor($order);
        $this->assertSame('Follow up', $next?->summary ?: $next?->type?->name);
        $this->assertSame('danger', match ($next?->displayState()) {
            'overdue' => 'danger',
            'today' => 'warning',
            'planned' => 'success',
            default => null,
        });

        $records = Order::query()->whereKey($order->getKey())->get();
        $action = $bulk->getActionFunction();
        if (is_callable($action)) {
            $action($records, ['operation' => 'add', 'user_id' => $user->id]);
            $action($records, ['operation' => 'remove', 'user_id' => $user->id]);
            $action($records, ['operation' => 'add', 'user_id' => 999999]);
        }

        $this->assertSame('manageChatterFollowers', $bulk->getName());

        $launch = LaunchActivityPlanAction::make('onboarding');
        $this->assertInstanceOf(Action::class, $launch);

        $this->assertInstanceOf(\Filament\Schemas\Components\Livewire::class, ChatterEntry::make());

        foreach ([
            ActivityTypeResource::class,
            AliasResource::class,
            BlacklistResource::class,
            CannedResponseResource::class,
            TemplateResource::class,
        ] as $resource) {
            $listPage = array_values($resource::getPages())[0]->getPage();
            $page = Livewire::test($listPage)->instance();
            $resource::form(Schema::make($page));
            $resource::table(Table::make($page));
            $this->assertNotEmpty($resource::getPages());
        }

        $widget = app(ChatterActivityWidget::class);
        $method = new \ReflectionMethod($widget, 'getViewData');
        $data = $method->invoke($widget);
        $this->assertArrayHasKey('late', $data);
        $this->assertTrue($data['late']->isNotEmpty());

        auth()->logout();
        $empty = $method->invoke($widget);
        $this->assertTrue($empty['late']->isEmpty());
    }

    public function test_model_accessors_and_simple_classes(): void
    {
        $order = Order::query()->create(['reference' => 'M-1', 'status' => 'draft']);
        $user = $this->user();
        $this->actingAs($user);

        $message = $order->chatter()->note('body');
        $this->assertInstanceOf(Message::class, $message);

        Preference::query()->create([
            'user_type' => $user->getMorphClass(),
            'user_id' => $user->getKey(),
            'include_signature' => true,
            'signature' => 'Regards',
            'channel' => 'mail',
        ]);
        $this->assertTrue(Preference::forActor($user)->exists);

        Reaction::query()->create([
            'message_id' => $message->id,
            'emoji' => '👍',
            'actor_type' => $user->getMorphClass(),
            'actor_id' => $user->getKey(),
        ]);

        TrackingValue::query()->create([
            'message_id' => $message->id,
            'field' => 'status',
            'label' => 'Status',
            'value_type' => 'string',
            'old_display' => 'a',
            'new_display' => 'b',
            'sort' => 0,
        ]);

        LinkPreview::query()->create([
            'message_id' => $message->id,
            'url' => 'https://example.com',
            'title' => 'Example',
        ]);

        CannedResponse::query()->create([
            'shortcut' => 'hello',
            'body' => 'Hi there',
        ]);

        Template::query()->create([
            'name' => 'T1',
            'key' => 't1',
            'mail_subject' => 'Sub',
            'body' => 'Body',
        ]);

        ScheduledMessage::query()->create([
            'subject_type' => $order->getMorphClass(),
            'subject_id' => $order->getKey(),
            'body' => 'later',
            'scheduled_at' => now()->addHour(),
            'kind' => 'comment',
        ]);

        $plan = ActivityPlan::query()->create(['name' => 'Plan', 'key' => 'plan-cov']);
        ActivityPlanLine::query()->create([
            'plan_id' => $plan->id,
            'type_key' => 'todo',
            'delay' => '1 day',
            'summary' => 'Do it',
            'sort' => 0,
        ]);

        Alias::query()->create([
            'local_part' => 'orders-cov',
            'target_subject_type' => Order::class,
        ]);

        Blacklist::query()->create(['email' => 'bad@example.com', 'reason' => 'spam']);
        Follower::query()->create([
            'subject_type' => $order->getMorphClass(),
            'subject_id' => $order->getKey(),
            'actor_type' => $user->getMorphClass(),
            'actor_id' => $user->getKey(),
        ]);
        $this->assertTrue(Follower::query()->forSubject($order)->exists());

        Attachment::query()->create([
            'uuid' => (string) Str::uuid(),
            'subject_type' => $order->getMorphClass(),
            'subject_id' => $order->getKey(),
            'message_id' => $message->id,
            'disk' => 'local',
            'path' => 'files/a.txt',
            'name' => 'a.txt',
            'mime' => 'text/plain',
            'size' => 3,
        ]);

        Subtype::query()->create([
            'key' => 'custom-cov',
            'name' => 'Custom',
            'subject_type' => '',
            'is_default' => false,
            'internal' => false,
        ]);
        $this->assertNotNull(Subtype::findFor('custom-cov', Order::class));
        $this->assertNotNull(Subtype::query()->first()->children());
        $this->assertNull(Subtype::query()->first()->parent);

        ChatterNotification::query()->create([
            'message_id' => $message->id,
            'recipient_type' => $user->getMorphClass(),
            'recipient_id' => $user->getKey(),
            'channel' => 'mail',
            'status' => 'pending',
        ]);

        $typeId = ActivityType::query()->first()->id;

        $activity = Activity::query()->create([
            'subject_type' => $order->getMorphClass(),
            'subject_id' => $order->getKey(),
            'activity_type_id' => $typeId,
            'summary' => null,
            'status' => 'done',
            'completed_at' => now(),
            'due_at' => now(),
        ]);
        $this->assertSame('done', $activity->displayState());
        $this->assertInstanceOf(MorphTo::class, $activity->subject());
        $this->assertInstanceOf(BelongsTo::class, $activity->type());
        $this->assertInstanceOf(MorphTo::class, $activity->assignee());
        $this->assertInstanceOf(MorphTo::class, $activity->requester());
        $this->assertInstanceOf(BelongsTo::class, $activity->message());

        $cancelled = Activity::query()->create([
            'subject_type' => $order->getMorphClass(),
            'subject_id' => $order->getKey(),
            'activity_type_id' => $typeId,
            'status' => 'cancelled',
            'cancelled_at' => now(),
            'due_at' => now()->addDay(),
        ]);
        $this->assertSame('cancelled', $cancelled->displayState());

        $today = Activity::query()->create([
            'subject_type' => $order->getMorphClass(),
            'subject_id' => $order->getKey(),
            'activity_type_id' => $typeId,
            'status' => 'open',
            'due_at' => now(),
            'summary' => '',
        ]);
        $this->assertSame('today', $today->displayState());

        $planned = Activity::query()->create([
            'subject_type' => $order->getMorphClass(),
            'subject_id' => $order->getKey(),
            'activity_type_id' => $typeId,
            'status' => 'open',
            'due_at' => now()->addWeek(),
        ]);
        $this->assertSame('planned', $planned->displayState());

        $noDue = new Activity(['status' => 'open', 'due_at' => null]);
        $this->assertSame('planned', $noDue->displayState());

        $event = new ChatterUpdated('chatter.test');
        $this->assertSame('ChatterUpdated', $event->broadcastAs());
        $this->assertNotEmpty($event->broadcastOn());

        $plugin = ChatterPlugin::make()
            ->systemAuthor('Bot')
            ->assistant(\stdClass::class)
            ->translator(\stdClass::class)
            ->channel(\stdClass::class)
            ->resolveSenderUsing(fn () => null)
            ->notificationActionsUsing(fn () => [])
            ->settingsNavigation(false);
        $this->assertSame('chatter', $plugin->getId());
        $this->assertFileExists(ChatterPlugin::stylesheetPath());
        $this->assertStringContainsString('filament-chatter', ChatterPlugin::stylesheetHref());

        $this->assertTrue(ChatterContext::allowsTracking());
        $this->assertTrue(ChatterContext::allowsSubscription());
        $this->assertTrue(ChatterContext::allowsLogging());
        $this->assertFalse(ChatterContext::isPaused());
        Order::withoutChatter(fn () => true);
        Order::withoutChatterSubscription(fn () => true);
        Order::withoutChatterTracking(fn () => true);

        $this->assertSame('', app(HtmlSanitizer::class)->clean(null));
        $this->assertSame('', app(HtmlSanitizer::class)->clean('   '));
    }
}
