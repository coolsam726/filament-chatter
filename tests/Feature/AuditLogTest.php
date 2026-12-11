<?php

declare(strict_types=1);

namespace Coolsam\Chatter\Tests\Feature;

use Coolsam\Chatter\Filament\Pages\AuditLog;
use Coolsam\Chatter\Models\Message;
use Coolsam\Chatter\Tests\Models\Order;
use Coolsam\Chatter\Tests\Models\Ticket;
use Coolsam\Chatter\Tests\Models\User;
use Coolsam\Chatter\Tests\TestCase;
use Filament\Facades\Filament;
use Livewire\Livewire;

class AuditLogTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Filament::bootCurrentPanel();
    }

    public function test_audit_log_lists_messages_including_system_tracking(): void
    {
        $staff = User::query()->create([
            'name' => 'Auditor',
            'email' => 'auditor@example.com',
            'is_internal' => true,
            'can_view' => true,
            'can_update' => true,
        ]);
        $other = User::query()->create([
            'name' => 'Other Actor',
            'email' => 'other-actor@example.com',
            'is_internal' => true,
            'can_view' => true,
            'can_update' => true,
        ]);
        $order = Order::query()->create(['reference' => 'SO-AUDIT', 'status' => 'draft']);

        $this->actingAs($staff);

        $comment = $order->chatter()->post('Shipped the crate', authorize: false);
        $note = $order->chatter()->note('Internal only');

        $order->update(['status' => 'confirmed']);
        $tracked = Message::query()->where('kind', 'system')->whereHas('trackingValues')->first();
        $this->assertInstanceOf(Message::class, $tracked);

        $todo = $order->chatter()->scheduleActivity('todo', due: now()->addDay(), summary: 'Audit todo');
        $activityMessage = $order->chatter()->completeActivity($todo, 'Done for audit');

        $this->actingAs($other);
        $otherComment = $order->chatter()->post('From someone else', authorize: false);

        $this->actingAs($staff);

        Livewire::test(AuditLog::class)
            ->assertSuccessful()
            ->assertSee('Audit log')
            ->assertCanSeeTableRecords([$comment, $note, $tracked, $activityMessage, $otherComment])
            ->assertSee('Shipped the crate')
            ->assertSee('Internal only')
            ->assertSee('Auditor')
            ->assertSee('Other Actor');
    }

    public function test_audit_log_filters_by_model_actor_and_type(): void
    {
        $staff = User::query()->create([
            'name' => 'Filter Staff',
            'email' => 'filter-staff@example.com',
            'is_internal' => true,
            'can_view' => true,
            'can_update' => true,
        ]);
        $other = User::query()->create([
            'name' => 'Filter Other',
            'email' => 'filter-other@example.com',
            'is_internal' => true,
            'can_view' => true,
            'can_update' => true,
        ]);
        $order = Order::query()->create(['reference' => 'SO-FILTER', 'status' => 'draft']);
        $ticket = Ticket::query()->create([
            'name' => 'Ticket for audit',
        ]);

        $this->actingAs($staff);
        $orderComment = $order->chatter()->post('Order comment', authorize: false);
        $orderNote = $order->chatter()->note('Order note');
        $order->update(['status' => 'confirmed']);
        $tracked = Message::query()
            ->where('kind', 'system')
            ->where('subject_type', $order->getMorphClass())
            ->whereHas('trackingValues')
            ->first();
        $this->assertInstanceOf(Message::class, $tracked);

        $todo = $order->chatter()->scheduleActivity('todo', due: now()->addDay());
        $activityMessage = $order->chatter()->completeActivity($todo);

        $this->actingAs($other);
        $ticketComment = $ticket->chatter()->post('Ticket comment', authorize: false);

        $this->actingAs($staff);

        Livewire::test(AuditLog::class)
            ->filterTable('model', $order->getMorphClass())
            ->assertCanSeeTableRecords([$orderComment, $orderNote, $tracked, $activityMessage])
            ->assertCanNotSeeTableRecords([$ticketComment]);

        Livewire::test(AuditLog::class)
            ->filterTable('actor', $other->getMorphClass().'|'.$other->getKey())
            ->assertCanSeeTableRecords([$ticketComment])
            ->assertCanNotSeeTableRecords([$orderComment, $orderNote]);

        Livewire::test(AuditLog::class)
            ->filterTable('type', 'note')
            ->assertCanSeeTableRecords([$orderNote])
            ->assertCanNotSeeTableRecords([$orderComment, $tracked, $activityMessage, $ticketComment]);

        Livewire::test(AuditLog::class)
            ->filterTable('type', 'system')
            ->assertCanSeeTableRecords([$tracked])
            ->assertCanNotSeeTableRecords([$orderComment, $orderNote, $activityMessage, $ticketComment]);

        Livewire::test(AuditLog::class)
            ->filterTable('type', 'activity')
            ->assertCanSeeTableRecords([$activityMessage])
            ->assertCanNotSeeTableRecords([$orderComment, $orderNote, $tracked, $ticketComment]);
    }

    public function test_audit_log_requires_authentication(): void
    {
        $this->assertFalse(AuditLog::canAccess());

        $user = User::query()->create([
            'name' => 'Panel User',
            'email' => 'panel-user@example.com',
            'is_internal' => true,
            'can_view' => true,
            'can_update' => true,
        ]);

        $this->actingAs($user);

        $this->assertTrue(AuditLog::canAccess());
    }
}
