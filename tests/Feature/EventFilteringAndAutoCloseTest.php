<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\Event;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EventFilteringAndAutoCloseTest extends TestCase
{
    use RefreshDatabase;

    private function makeUser(bool $isAdmin = false, string $name = 'User'): User
    {
        return User::factory()->create([
            'name' => $name,
            'is_admin' => $isAdmin,
        ]);
    }

    private function makeEvent(User $owner, array $overrides = []): Event
    {
        return Event::create(array_merge([
            'user_id' => $owner->id,
            'name' => 'Sample Celebration',
            'event_date' => now()->addDays(10)->toDateString(),
            'location' => 'Dar es Salaam',
            'card_template' => 'elegant',
            'status' => 'active',
        ], $overrides));
    }

    public function test_auto_close_marks_events_older_than_five_days_completed_and_logs_activity(): void
    {
        $owner = $this->makeUser(false, 'Owner');

        $sixDaysAgo = $this->makeEvent($owner, [
            'name' => 'Old Wedding',
            'event_date' => now()->subDays(6)->toDateString(),
            'status' => 'active',
        ]);
        $fiveDaysAgo = $this->makeEvent($owner, [
            'name' => 'Grace Period Wedding',
            'event_date' => now()->subDays(5)->toDateString(),
            'status' => 'active',
        ]);
        $todayEvent = $this->makeEvent($owner, [
            'name' => 'Today Wedding',
            'event_date' => now()->toDateString(),
            'status' => 'active',
        ]);
        $cancelledOld = $this->makeEvent($owner, [
            'name' => 'Cancelled Old Event',
            'event_date' => now()->subDays(10)->toDateString(),
            'status' => 'cancelled',
        ]);

        $this->artisan('events:auto-close')
            ->expectsOutput('Auto-closed 1 expired event.')
            ->assertExitCode(0);

        $this->assertSame('completed', $sixDaysAgo->fresh()->status);
        $this->assertSame('active', $fiveDaysAgo->fresh()->status);
        $this->assertSame('active', $todayEvent->fresh()->status);
        $this->assertSame('cancelled', $cancelledOld->fresh()->status);

        $this->assertDatabaseHas('activity_logs', [
            'event_id' => $sixDaysAgo->id,
            'action' => 'event_auto_closed',
        ]);

        // Running again should not duplicate logs.
        $this->artisan('events:auto-close')
            ->expectsOutput('Auto-closed 0 expired events.')
            ->assertExitCode(0);

        $this->assertSame(1, ActivityLog::where('event_id', $sixDaysAgo->id)->where('action', 'event_auto_closed')->count());
    }

    public function test_events_index_auto_closes_expired_events_and_defaults_to_active_upcoming_only(): void
    {
        $owner = $this->makeUser(false, 'Owner One');

        $upcoming = $this->makeEvent($owner, [
            'name' => 'Upcoming Gala',
            'event_date' => now()->addDays(7)->toDateString(),
            'status' => 'active',
        ]);
        $today = $this->makeEvent($owner, [
            'name' => 'Today Gala',
            'event_date' => now()->toDateString(),
            'status' => 'active',
        ]);
        $recentlyPassed = $this->makeEvent($owner, [
            'name' => 'Yesterday Gala',
            'event_date' => now()->subDays(2)->toDateString(),
            'status' => 'active',
        ]);
        $expired = $this->makeEvent($owner, [
            'name' => 'Expired Gala',
            'event_date' => now()->subDays(7)->toDateString(),
            'status' => 'active',
        ]);

        $response = $this->actingAs($owner)->get(route('events.index'));
        $response->assertOk();

        // Expired event (> 5 days ago) is automatically closed on visit.
        $this->assertSame('completed', $expired->fresh()->status);
        $this->assertSame('active', $recentlyPassed->fresh()->status);

        // Default view shows only the 2 active upcoming/today events.
        $response->assertSee('Showing 2 events');
        $response->assertSee('data-filter="active" class="filter-pill filter-pill-active"', false);
        $response->assertDontSee('id="owner-filter"', false);

        // Switching to ?status=closed displays the closed event.
        $closedResponse = $this->actingAs($owner)->get(route('events.index', ['status' => 'closed']));
        $closedResponse->assertOk();
        $closedResponse->assertSee('Showing 1 event');
        $closedResponse->assertSee('data-filter="closed" class="filter-pill filter-pill-active"', false);
    }

    public function test_admin_sees_owner_filter_and_all_events_in_events_index(): void
    {
        $admin = $this->makeUser(true, 'Super Admin');
        $ownerA = $this->makeUser(false, 'Alice Host');
        $ownerB = $this->makeUser(false, 'Bob Host');

        $this->makeEvent($ownerA, ['name' => 'Alice Wedding', 'event_date' => now()->addDays(5)->toDateString()]);
        $this->makeEvent($ownerB, ['name' => 'Bob Wedding', 'event_date' => now()->addDays(12)->toDateString()]);

        $response = $this->actingAs($admin)->get(route('events.index'));
        $response->assertOk();
        $response->assertSee('id="owner-filter"', false);
        $response->assertSee('Alice Host');
        $response->assertSee('Bob Host');
        $response->assertSee('Showing 2 events');
    }
}
