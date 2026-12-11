<?php

declare(strict_types=1);

namespace Coolsam\Chatter\Tests\Feature;

use Coolsam\Chatter\Tests\Models\Ticket;
use Coolsam\Chatter\Tests\Models\User;
use Coolsam\Chatter\Tests\TestCase;
use Filament\Facades\Filament;
use Filament\Support\Facades\FilamentAsset;

class ChatterStylesheetTest extends TestCase
{
    public function test_the_panel_page_links_the_package_stylesheet(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Filament::bootCurrentPanel();

        $styles = FilamentAsset::getStyles();
        $chatter = null;

        foreach ($styles as $style) {
            if ($style->getId() === 'filament-chatter') {
                $chatter = $style;
            }
        }

        $this->assertNotNull($chatter);
        $this->assertSame('coolsam/filament-chatter', $chatter->getPackage());
        $this->assertStringEndsWith('resources/css/chatter.css', (string) $chatter->getPath());

        $user = User::query()->create([
            'name' => 'Staff',
            'email' => 'staff-styles@example.com',
            'is_internal' => true,
            'can_view' => true,
            'can_update' => true,
        ]);
        $ticket = Ticket::query()->create(['name' => 'T-1']);
        $ticket->chatter()->post('Opened the ticket', authorize: false);

        $this->actingAs($user);

        $page = $this->get('/admin/tickets/'.$ticket->getKey());
        $page->assertOk();

        $html = $page->getContent();
        $head = str($html)->before('<body')->toString();

        $this->assertStringContainsString('fc-panel', $html);
        $this->assertStringContainsString('/filament-chatter/chatter.css', $head);
        $this->assertStringContainsString('rel="stylesheet"', $head);

        $css = $this->get('/filament-chatter/chatter.css');
        $css->assertOk();
        $css->assertHeader('content-type', 'text/css; charset=UTF-8');
        $sheet = $css->streamedContent();
        $this->assertStringContainsString('.fc-panel', $sheet);
        // Flat column: no white/gray-900 card surface on the panel shell.
        $this->assertMatchesRegularExpression(
            '/\.fc-panel\s*\{[^}]*background:\s*transparent/s',
            $sheet,
        );
        // Two-state affixed header: rest has no chrome; scrolled uses soft shadow on page tokens.
        $this->assertStringContainsString('.fc-toolbar.is-affixed', $sheet);
        $this->assertStringContainsString('box-shadow: 0 2px 6px', $sheet);
        $this->assertStringContainsString('background: var(--gray-50)', $sheet);
        $this->assertStringContainsString('.fc-split-chatter .fc-scroll', $sheet);
    }
}
