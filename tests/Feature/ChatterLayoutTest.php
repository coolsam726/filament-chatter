<?php

declare(strict_types=1);

namespace Coolsam\Chatter\Tests\Feature;

use Coolsam\Chatter\Tests\Models\Ticket;
use Coolsam\Chatter\Tests\Models\User;
use Coolsam\Chatter\Tests\Resources\Pages\ViewTicket;
use Coolsam\Chatter\Tests\TestCase;
use Filament\Facades\Filament;
use Filament\Support\Enums\Width;
use Livewire\Livewire;

class ChatterLayoutTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Filament::bootCurrentPanel();
    }

    public function test_the_record_and_chatter_use_an_odoo_style_split_wrapper(): void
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

        $this->assertStringContainsString('fc-split-page', $html);
        $this->assertStringContainsString('fc-split', $html);
        $this->assertStringContainsString('fc-split-main', $html);
        $this->assertStringContainsString('fc-split-body', $html);
        $this->assertStringContainsString('fc-split-chatter', $html);
        $this->assertStringContainsString('fc-split-resizer', $html);
        $this->assertStringContainsString('fc-split-handle', $html);
        $this->assertStringContainsString('role="separator"', $html);
        $this->assertStringContainsString('filament-chatter:panel-width', $html);
        $this->assertStringContainsString('fi-width-7xl', $html);

        // maxWidth body wrapper holds header/actions; chatter is a sibling after it.
        $bodyStart = strpos($html, 'fc-split-body');
        $resizerStart = strpos($html, 'fc-split-resizer');
        $chatterStart = strpos($html, 'fc-split-chatter');
        $this->assertNotFalse($bodyStart);
        $this->assertNotFalse($resizerStart);
        $this->assertNotFalse($chatterStart);
        $this->assertGreaterThan($bodyStart, $resizerStart);
        $this->assertGreaterThan($resizerStart, $chatterStart);

        $bodyChunk = substr($html, $bodyStart, $resizerStart - $bodyStart);
        $this->assertStringContainsString('fi-header', $bodyChunk);
        $this->assertStringContainsString('fi-header-heading', $bodyChunk);
        $this->assertStringContainsString('fi-header-actions-ctn', $bodyChunk);
        $this->assertStringContainsString('layoutProbe', $bodyChunk);
        $this->assertStringNotContainsString('fc-split-chatter', $bodyChunk);
        $this->assertStringContainsString('fi-width-7xl', substr($html, $bodyStart, 80));

        $chatterChunk = explode('</aside>', substr($html, $chatterStart), 2)[0];
        $this->assertStringNotContainsString('fi-header', $chatterChunk);
        $this->assertStringNotContainsString('fi-header-actions-ctn', $chatterChunk);
        $this->assertStringNotContainsString('layoutProbe', $chatterChunk);
        $this->assertStringNotContainsString('fi-width-7xl', $chatterChunk);

        $formColumns = $component->instance()->getSchema('form')->getColumns();

        $this->assertSame(1, $formColumns['default'] ?? null);
        $this->assertSame(1, $formColumns['lg'] ?? null);

        $this->assertContains('fc-split-page', $component->instance()->getPageClasses());
        $this->assertSame(Width::Full, $component->instance()->getMaxContentWidth());
        $this->assertSame(Width::SevenExtraLarge, $component->instance()->getChatterBodyMaxContentWidth());

        // Filament only styles .fi-main.fi-width-*; body needs package CSS for the same tokens.
        $css = $this->get('/filament-chatter/chatter.css');
        $css->assertOk();
        $sheet = $css->streamedContent();
        $this->assertMatchesRegularExpression(
            '/\.fc-split-body\.fi-width-7xl\s*\{\s*max-width:\s*var\(--container-7xl/s',
            $sheet,
        );
        $this->assertDoesNotMatchRegularExpression(
            '/\.fc-split-body\.fi-width-full\s*\{\s*max-width:\s*var\(--container-/s',
            $sheet,
        );
        $this->assertMatchesRegularExpression(
            '/\.fc-split-body\.fi-width-full\s*\{\s*max-width:\s*100%/s',
            $sheet,
        );

        // Split page zeroes fi-main gutters so chatter can flush right; equal
        // Filament lg:px-8 padding lives on .fc-split-main (outside max-width).
        $this->assertMatchesRegularExpression(
            '/\.fi-main:has\(\.fc-split-page\)\s*\{[^}]*padding-inline:\s*0/s',
            $sheet,
        );
        $this->assertMatchesRegularExpression(
            '/\.fc-split-main\s*\{[^}]*padding-inline:\s*var\(--spacing-8,\s*2rem\)/s',
            $sheet,
        );
        $this->assertDoesNotMatchRegularExpression(
            '/\.fc-split-main\s*\{[^}]*padding-inline-end:\s*0\.85rem/s',
            $sheet,
        );
    }
}
