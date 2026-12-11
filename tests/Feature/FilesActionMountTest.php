<?php

declare(strict_types=1);

namespace Coolsam\Chatter\Tests\Feature;

use Coolsam\Chatter\Livewire\ChatterPanel;
use Coolsam\Chatter\Tests\Models\Order;
use Coolsam\Chatter\Tests\Models\OrderItem;
use Coolsam\Chatter\Tests\Models\User;
use Coolsam\Chatter\Tests\Resources\Pages\EditOrder;
use Coolsam\Chatter\Tests\Resources\RelationManagers\OrderItemsRelationManager;
use Coolsam\Chatter\Tests\TestCase;
use Filament\Facades\Filament;
use Livewire\Livewire;

class FilesActionMountTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Filament::bootCurrentPanel();
    }

    public function test_files_action_does_not_mount_on_edit_pages_with_relation_managers(): void
    {
        $staff = User::query()->create([
            'name' => 'Staff',
            'email' => 'staff-files-mount@example.com',
            'is_internal' => true,
            'can_view' => true,
            'can_update' => true,
        ]);
        $order = Order::query()->create(['reference' => 'SO-files', 'status' => 'draft']);
        OrderItem::query()->create([
            'order_id' => $order->getKey(),
            'name' => 'Line A',
        ]);

        $this->actingAs($staff);

        $page = Livewire::test(EditOrder::class, [
            'record' => $order->getKey(),
        ])->assertOk();

        $html = $page->html();

        $this->assertStringContainsString(OrderItemsRelationManager::class, $html);
        $this->assertStringContainsString('Order items', $html);
        $this->assertStringContainsString('Line A', $html);
        $this->assertStringNotContainsString('fc-files-action', $html);
        $this->assertStringNotContainsString('Attach files', $html);

        $panel = Livewire::test(ChatterPanel::class, [
            'subjectType' => $order->getMorphClass(),
            'subjectId' => $order->getKey(),
            'portal' => false,
        ]);

        // OrderResource still uses attachments(open: true); that must not open Files.
        $panel->assertActionNotMounted('files')
            ->assertActionExists('files')
            ->mountAction('files')
            ->assertActionMounted('files');

        $schema = (new \ReflectionMethod($panel->instance(), 'getMountedActionSchema'))
            ->invoke($panel->instance());
        $this->assertNotNull($schema);
        $this->assertStringContainsString('fc-files-action', $schema->toHtml());
    }
}
