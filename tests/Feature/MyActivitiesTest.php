<?php

declare(strict_types=1);

namespace Coolsam\Chatter\Tests\Feature;

use Coolsam\Chatter\Filament\Pages\MyActivities;
use Coolsam\Chatter\Tests\Models\Order;
use Coolsam\Chatter\Tests\Models\User;
use Coolsam\Chatter\Tests\TestCase;
use Filament\Facades\Filament;
use Livewire\Livewire;

class MyActivitiesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Filament::bootCurrentPanel();
    }

    public function test_my_activities_lists_activities_for_the_signed_in_user(): void
    {
        $owner = User::query()->create([
            'name' => 'Owner',
            'email' => 'owner@example.com',
            'is_internal' => true,
            'can_view' => true,
            'can_update' => true,
        ]);
        $someoneElse = User::query()->create([
            'name' => 'Someone Else',
            'email' => 'else@example.com',
            'is_internal' => true,
            'can_view' => true,
            'can_update' => true,
        ]);
        $order = Order::query()->create(['reference' => 'SO-ACT', 'status' => 'draft']);

        $this->actingAs($owner);

        $open = $order->chatter()->scheduleActivity('todo', due: now()->addDay(), summary: 'Follow up with the customer');
        $rescheduleMe = $order->chatter()->scheduleActivity('todo', due: now()->addWeek(), summary: 'Reschedule me');
        $tomorrowMe = $order->chatter()->scheduleActivity('todo', due: now()->addWeeks(2), summary: 'Tomorrow me');
        $onThread = $order->chatter()->scheduleActivity('todo', due: now(), summary: 'To-do');
        $order->chatter()->completeActivity($onThread, 'Done');
        $onThread->refresh();
        $assignedAway = $order->chatter()->scheduleActivity(
            'call',
            due: now()->addDay(),
            assignee: $someoneElse,
            summary: 'Call assigned to someone else',
        );

        $this->assertSame($owner->getMorphClass(), $open->assignee_type);
        $this->assertSame($owner->getKey(), $open->assignee_id);
        $this->assertSame('done', $onThread->status);
        $this->assertTrue(
            $order->chatter()->messages($owner)->whereKey($onThread->message_id)->exists(),
        );

        $listed = Livewire::test(MyActivities::class)
            ->instance()
            ->getFilteredSortedTableQuery()
            ->pluck('id');

        $this->assertTrue($listed->contains($open->id));
        $this->assertTrue($listed->contains($onThread->id));
        $this->assertFalse($listed->contains($assignedAway->id));

        Livewire::test(MyActivities::class)
            ->assertCanSeeTableRecords([$open, $onThread])
            ->assertCanNotSeeTableRecords([$assignedAway])
            ->assertSee('Follow up with the customer')
            ->assertSee('To-do')
            ->assertDontSee('Call assigned to someone else')
            ->callTableAction('complete', $open)
            ->assertHasNoErrors()
            ->callTableAction('rescheduleToday', $rescheduleMe)
            ->assertHasNoErrors()
            ->callTableAction('rescheduleTomorrow', $tomorrowMe)
            ->assertHasNoErrors();

        $this->assertSame('done', $open->fresh()->status);
        $this->assertTrue($rescheduleMe->fresh()->due_at?->isSameDay(now()) ?? false);
        $this->assertTrue($tomorrowMe->fresh()->due_at?->isSameDay(now()->addDay()) ?? false);
    }
}
