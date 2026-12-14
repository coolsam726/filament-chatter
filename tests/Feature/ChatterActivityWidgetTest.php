<?php

declare(strict_types=1);

namespace Coolsam\Chatter\Tests\Feature;

use Coolsam\Chatter\Tests\Models\Order;
use Coolsam\Chatter\Tests\Models\User;
use Coolsam\Chatter\Tests\TestCase;
use Coolsam\Chatter\Widgets\ChatterActivityWidget;
use Filament\Facades\Filament;
use Livewire\Livewire;

class ChatterActivityWidgetTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Filament::bootCurrentPanel();
    }

    public function test_widget_can_complete_and_reschedule_open_activities(): void
    {
        $user = User::query()->create([
            'name' => 'Widget User',
            'email' => 'widget@example.com',
            'is_internal' => true,
            'can_view' => true,
            'can_update' => true,
        ]);
        $order = Order::query()->create(['reference' => 'W-1', 'status' => 'draft']);
        $this->actingAs($user);

        $late = $order->chatter()->scheduleActivity('todo', due: now()->subDay(), summary: 'Overdue');
        $planned = $order->chatter()->scheduleActivity('todo', due: now()->addWeek(), summary: 'Later');

        Livewire::test(ChatterActivityWidget::class)
            ->assertSee('Overdue')
            ->call('reschedule', $late->id, 'today')
            ->assertHasNoErrors()
            ->call('complete', $planned->id)
            ->assertHasNoErrors();

        $this->assertTrue($late->fresh()->due_at?->isSameDay(now()) ?? false);
        $this->assertSame('done', $planned->fresh()->status);
    }
}
