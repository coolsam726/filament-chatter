<?php

declare(strict_types=1);

namespace Coolsam\Chatter\Tests\Feature;

use Coolsam\Chatter\Tests\Models\Ticket;
use Coolsam\Chatter\Tests\Models\User;
use Coolsam\Chatter\Tests\Resources\Pages\ViewTicket;
use Coolsam\Chatter\Tests\Resources\Pages\ViewTicketWithPreview;
use Coolsam\Chatter\Tests\TestCase;
use Filament\Facades\Filament;
use Livewire\Livewire;

class SidePaneTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Filament::bootCurrentPanel();

        $this->app['view']->addLocation(__DIR__.'/../views');
    }

    public function test_the_side_pane_shows_activity_when_the_host_has_no_preview(): void
    {
        $user = $this->staff();
        $ticket = Ticket::query()->create(['name' => 'T-pane']);

        $this->actingAs($user);

        $html = Livewire::test(ViewTicket::class, [
            'record' => $ticket->getKey(),
        ])->assertOk()->html();

        $this->assertStringContainsString('fc-split-chatter', $html);
        $this->assertStringContainsString('fc-side-pane-activity', $html);
        $this->assertStringNotContainsString('fc-side-pane-modes', $html);
        $this->assertStringNotContainsString('preview-probe', $html);
        $this->assertStringContainsString('filament-chatter:panel-width', $html);
    }

    public function test_a_host_preview_renders_in_the_side_pane_and_activity_stays_mounted(): void
    {
        $user = $this->staff();
        $ticket = Ticket::query()->create(['name' => 'T-preview']);

        $this->actingAs($user);

        $component = Livewire::test(ViewTicketWithPreview::class, [
            'record' => $ticket->getKey(),
        ])->assertOk();

        $component
            ->assertSee('Activity')
            ->assertSee('Preview');

        $this->assertStringContainsString('fc-side-pane-preview is-hidden', $component->html());

        $html = $component->html();
        $this->assertStringContainsString('fc-side-pane-activity', $html);
        $this->assertStringContainsString('wire:click="showSidePanePreview"', $html);

        $component->call('showSidePanePreview')
            ->assertSet('sidePaneMode', 'preview')
            ->assertSee('Ticket preview');

        $previewHtml = $component->html();
        $this->assertStringContainsString('preview-probe', $previewHtml);
        $this->assertStringContainsString('fc-side-pane-activity is-hidden', $previewHtml);
        $this->assertStringContainsString('Coolsam\\Chatter\\Livewire\\ChatterPanel', $previewHtml);

        $component->call('showSidePaneActivity')
            ->assertSet('sidePaneMode', 'activity');

        $this->assertStringContainsString('fc-side-pane-preview is-hidden', $component->html());

        $this->assertStringContainsString('Ticket preview', $component->instance()->sidePanePreviewHtml());
    }

    public function test_preview_html_renders_a_view(): void
    {
        $user = $this->staff();
        $ticket = Ticket::query()->create(['name' => 'T-view']);

        $this->actingAs($user);

        $component = Livewire::test(ViewTicketWithPreview::class, [
            'record' => $ticket->getKey(),
        ]);

        $component->set('previewAsView', true)->call('showSidePanePreview');

        $this->assertStringContainsString('Ticket preview', $component->instance()->sidePanePreviewHtml());
    }

    public function test_preview_mode_is_ignored_when_the_host_has_no_preview(): void
    {
        $user = $this->staff();
        $ticket = Ticket::query()->create(['name' => 'T-none']);

        $this->actingAs($user);

        Livewire::test(ViewTicket::class, [
            'record' => $ticket->getKey(),
        ])
            ->call('showSidePanePreview')
            ->assertSet('sidePaneMode', 'activity');
    }

    private function staff(): User
    {
        return User::query()->create([
            'name' => 'Staff',
            'email' => 'staff-pane@example.com',
            'is_internal' => true,
            'can_view' => true,
            'can_update' => true,
        ]);
    }
}
