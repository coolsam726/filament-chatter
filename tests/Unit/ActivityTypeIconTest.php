<?php

declare(strict_types=1);

namespace Coolsam\Chatter\Tests\Unit;

use Coolsam\Chatter\Models\ActivityType;
use PHPUnit\Framework\TestCase;

class ActivityTypeIconTest extends TestCase
{
    public function test_it_resolves_default_heroicons_by_activity_type_key(): void
    {
        $type = new ActivityType(['key' => 'call', 'name' => 'Call', 'icon' => null]);

        $this->assertSame('heroicon-o-phone', $type->resolvedIcon());
    }

    public function test_it_prefers_a_custom_icon_when_set(): void
    {
        $type = new ActivityType(['key' => 'call', 'name' => 'Call', 'icon' => 'heroicon-o-bolt']);

        $this->assertSame('heroicon-o-bolt', $type->resolvedIcon());
    }
}
