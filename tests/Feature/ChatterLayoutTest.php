<?php

declare(strict_types=1);

namespace FilamentChatter\Tests\Feature;

use Filament\Facades\Filament;
use FilamentChatter\Tests\Models\Ticket;
use FilamentChatter\Tests\Models\User;
use FilamentChatter\Tests\Resources\Pages\ViewTicket;
use FilamentChatter\Tests\TestCase;
use Livewire\Livewire;

class ChatterLayoutTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Filament::bootCurrentPanel();
    }

    public function test_the_record_and_chatter_columns_fill_the_content_width(): void
    {
        $user = User::query()->create([
            'name' => 'Staff',
            'email' => 'staff-layout@example.com',
            'is_internal' => true,
            'can_view' => true,
            'can_update' => true,
        ]);
        $ticket = Ticket::query()->create(['name' => 'T-1']);

        $this->actingAs($user);

        $component = Livewire::test(ViewTicket::class, [
            'record' => $ticket->getKey(),
        ])->assertOk();

        $html = $component->html();

        $this->assertStringContainsString('repeat(12, minmax(0, 1fr))', $html);
        $this->assertStringContainsString('span 8 / span 8', $html);
        $this->assertStringContainsString('span 4 / span 4', $html);
        $this->assertStringContainsString('1 / -1', $html);
        $this->assertStringContainsString('width: 100%', $html);
        $this->assertStringNotContainsString('repeat(2, minmax(0, 1fr))', $html);

        $formColumns = $component->instance()->getSchema('form')->getColumns();

        $this->assertSame(1, $formColumns['default'] ?? null);
        $this->assertSame(1, $formColumns['lg'] ?? null);
    }
}
