<?php

declare(strict_types=1);

namespace Coolsam\Chatter\Tests\Feature;

use Filament\Facades\Filament;
use Coolsam\Chatter\Livewire\ChatterPanel;
use Coolsam\Chatter\Tests\Models\Ticket;
use Coolsam\Chatter\Tests\Models\User;
use Coolsam\Chatter\Tests\Policies\TicketAccessPolicy;
use Coolsam\Chatter\Tests\Policies\UpdateOnlyTicketPolicy;
use Coolsam\Chatter\Tests\Resources\Pages\ViewTicket;
use Coolsam\Chatter\Tests\TestCase;
use Illuminate\Support\Facades\Gate;
use Livewire\Livewire;

class ViewRecordPageTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Filament::bootCurrentPanel();
    }

    public function test_the_view_page_renders_when_the_record_has_no_view_policy(): void
    {
        $user = $this->staff();
        $ticket = $this->ticketWithMessage('Opened the ticket');

        $this->actingAs($user);

        Livewire::test(ViewTicket::class, [
            'record' => $ticket->getKey(),
        ])
            ->assertOk()
            ->assertSee('Opened the ticket');
    }

    public function test_the_view_page_renders_when_the_policy_has_no_view_method(): void
    {
        Gate::policy(Ticket::class, UpdateOnlyTicketPolicy::class);

        $user = $this->staff(canView: false, canUpdate: true);
        $ticket = $this->ticketWithMessage('Update without view');

        $this->actingAs($user);

        Livewire::test(ViewTicket::class, [
            'record' => $ticket->getKey(),
        ])
            ->assertOk()
            ->assertSee('Update without view');
    }

    public function test_the_view_page_renders_when_the_view_ability_is_granted(): void
    {
        Gate::policy(Ticket::class, TicketAccessPolicy::class);

        $user = $this->staff(canView: true, canUpdate: false);
        $ticket = $this->ticketWithMessage('Visible thread');

        $this->actingAs($user);

        Livewire::test(ViewTicket::class, [
            'record' => $ticket->getKey(),
        ])
            ->assertOk()
            ->assertSee('Visible thread');
    }

    public function test_the_view_page_is_forbidden_when_the_view_ability_is_denied(): void
    {
        Gate::policy(Ticket::class, TicketAccessPolicy::class);

        $user = $this->staff(canView: false, canUpdate: true);
        $ticket = $this->ticketWithMessage('Hidden thread');

        $this->actingAs($user);

        Livewire::test(ViewTicket::class, [
            'record' => $ticket->getKey(),
        ])->assertForbidden();
    }

    public function test_the_panel_is_forbidden_when_a_before_callback_denies_view(): void
    {
        Gate::before(fn (): bool => false);

        $user = $this->staff();
        $ticket = $this->ticketWithMessage('Secret thread');

        $this->actingAs($user);

        Livewire::test(ChatterPanel::class, [
            'subjectType' => $ticket->getMorphClass(),
            'subjectId' => $ticket->getKey(),
            'portal' => false,
        ])->assertForbidden();
    }

    public function test_the_panel_is_forbidden_in_strict_mode_without_a_view_method(): void
    {
        Filament::getPanel('admin')->strictAuthorization();

        $user = $this->staff();
        $ticket = $this->ticketWithMessage('Strict thread');

        $this->actingAs($user);

        Livewire::test(ChatterPanel::class, [
            'subjectType' => $ticket->getMorphClass(),
            'subjectId' => $ticket->getKey(),
            'portal' => false,
        ])->assertForbidden();
    }

    private function staff(bool $canView = true, bool $canUpdate = true): User
    {
        return User::query()->create([
            'name' => 'Staff',
            'email' => 'staff-'.bin2hex(random_bytes(4)).'@example.com',
            'is_internal' => true,
            'can_view' => $canView,
            'can_update' => $canUpdate,
        ]);
    }

    private function ticketWithMessage(string $body): Ticket
    {
        $ticket = Ticket::query()->create(['name' => 'T-1']);
        $ticket->chatter()->post($body, authorize: false);

        return $ticket;
    }
}
