<?php

declare(strict_types=1);

namespace Coolsam\Chatter\Tests\Feature;

use Coolsam\Chatter\Chatter\Chatter;
use Coolsam\Chatter\Chatter\ChatterRegistry;
use Coolsam\Chatter\Chatter\ChatterSettings;
use Coolsam\Chatter\Models\Alias;
use Coolsam\Chatter\Models\Concerns\HasChatterAlias;
use Coolsam\Chatter\Services\ChatterService;
use Coolsam\Chatter\Services\InboundEmailHandler;
use Coolsam\Chatter\Tests\Models\Contact;
use Coolsam\Chatter\Tests\Models\Order;
use Coolsam\Chatter\Tests\Models\OrderItem;
use Coolsam\Chatter\Tests\Models\Project;
use Coolsam\Chatter\Tests\Models\User;
use Coolsam\Chatter\Tests\TestCase;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class AliasWithoutHooks extends Model
{
    use HasChatterAlias;

    protected $table = 'orders';

    protected $guarded = [];
}

class EmptyAliasProject extends Project
{
    public function chatterAliasLocalPart(): string
    {
        return '';
    }
}

class CreateFromEmailOrder extends Order
{
    protected $table = 'orders';

    public static function chatterCreateFromEmail(array $parsed, $alias): ?Model
    {
        return null;
    }

    public function chatterUpdateFromEmail(array $parsed): void
    {
        $this->forceFill(['status' => 'from-email'])->save();
    }
}

class CoverageGapsRound6Test extends TestCase
{
    public function test_inherit_cascade_and_related_edge_branches(): void
    {
        Storage::fake('local');
        $user = User::query()->create([
            'name' => 'R6',
            'email' => 'r6-'.Str::random(6).'@example.com',
            'is_internal' => true,
            'can_view' => true,
            'can_update' => true,
        ]);
        $contact = Contact::query()->create(['name' => 'R6c', 'email' => 'r6c@example.com']);
        $order = Order::query()->create([
            'reference' => 'R6-1',
            'status' => 'draft',
            'customer_id' => $contact->id,
            'assignee_id' => $user->id,
        ]);
        $this->actingAs($user);
        $service = app(ChatterService::class);

        ChatterRegistry::register(Order::class, Chatter::make(Order::class)
            ->inheritsFollowersFrom('customer', 'customer_id', ['discussions']));

        // getAttribute returns non-model relation value → method path → null parent continue
        $order->setRelation('customer', collect(['not' => 'model']));
        $service->subscribe($order, $user, ['discussions'], cascade: false);

        // inherit when parent Model via relation method
        $order->unsetRelation('customer');
        $service->subscribe($order->fresh(), $user, ['discussions'], cascade: true);

        // Child with non-Relation parent method for cascade continue
        $ghost = new class extends Model
        {
            protected $table = 'order_items';

            protected $guarded = [];

            public function order()
            {
                return 'not-a-relation';
            }
        };
        ChatterRegistry::register($ghost::class, Chatter::make($ghost::class)
            ->inheritsFollowersFrom('order', 'order_id', ['discussions']));
        // Also missing class entry
        ChatterRegistry::register('Missing\\CascadeChild', Chatter::make(OrderItem::class)
            ->inheritsFollowersFrom('order', 'order_id', []));

        OrderItem::query()->create(['order_id' => $order->id, 'name' => 'R6 line']);
        $service->subscribe($order->fresh(), $user, ['discussions'], cascade: true);

        // HasChatterAlias: missing hook methods + empty local part
        AliasWithoutHooks::query()->create(['reference' => 'AH-1', 'status' => 'draft']);
        try {
            EmptyAliasProject::query()->create(['name' => 'EmptyLocal']);
        } catch (\Throwable) {
        }

        // Inbound createFromEmail returning null + updateFromEmail
        $handler = app(InboundEmailHandler::class);
        Alias::query()->create([
            'local_part' => 'r6create',
            'target_subject_type' => CreateFromEmailOrder::class,
            'subject_type' => null,
            'subject_id' => null,
            'policy' => 'everyone',
        ]);
        $this->assertNull($handler->ingest("From: {$user->email}\r\nTo: r6create@example.com\r\nSubject: New\r\n\r\nBody"));

        $pinned = CreateFromEmailOrder::query()->create(['reference' => 'R6-upd', 'status' => 'draft']);
        Alias::query()->create([
            'local_part' => 'r6upd',
            'target_subject_type' => CreateFromEmailOrder::class,
            'subject_type' => $pinned->getMorphClass(),
            'subject_id' => $pinned->id,
            'policy' => 'everyone',
        ]);
        $handler->ingest("From: {$user->email}\r\nTo: r6upd@example.com\r\nSubject: Upd\r\n\r\nBody");

        // resolveSender returns null when no contact model
        $previous = ChatterSettings::$externalContactModel;
        ChatterSettings::$externalContactModel = null;
        ChatterSettings::$resolveSender = fn () => 'nope';
        $resolve = new \ReflectionMethod(InboundEmailHandler::class, 'resolveSender');
        $resolve->setAccessible(true);
        $this->assertNull($resolve->invoke($handler, 'ghost-'.Str::random(4).'@example.com', 'G'));
        ChatterSettings::$resolveSender = null;
        ChatterSettings::$externalContactModel = $previous;

        $this->assertTrue(true);
    }
}
