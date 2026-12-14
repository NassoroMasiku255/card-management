<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\Guest;
use App\Models\Invitation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class MobileApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_returns_a_token_and_rejects_wrong_passwords(): void
    {
        $user = $this->makeUser();

        $this->postJson('/api/v1/login', ['email' => $user->email, 'password' => 'wrong'])
            ->assertStatus(422)->assertJsonValidationErrors('email');

        $token = $this->postJson('/api/v1/login', ['email' => $user->email, 'password' => 'password123', 'device_name' => 'Pixel'])
            ->assertOk()->assertJsonPath('user.id', $user->id)->json('token');

        $this->withToken($token)->getJson('/api/v1/me')->assertOk()->assertJsonPath('user.email', $user->email);
        $this->withToken($token)->postJson('/api/v1/logout')->assertOk();
        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_requests_without_a_token_get_401_json(): void
    {
        $this->get('/api/v1/events')->assertStatus(401)->assertJsonStructure(['message']);
    }

    public function test_events_list_only_active_events_the_user_is_assigned_to(): void
    {
        $user = $this->makeUser();
        $other = $this->makeUser();
        $assigned = $this->makeEvent($other);
        $assigned->users()->attach($user->id);
        $own = $this->makeEvent($user);
        $this->makeEvent($user, 'draft');
        $this->makeEvent($other);
        $this->makeGuest($own, 'attended');
        $this->makeGuest($own);

        Sanctum::actingAs($user);

        $events = $this->getJson('/api/v1/events')->assertOk()->json('events');

        $this->assertEqualsCanonicalizing([$assigned->id, $own->id], array_column($events, 'id'));
        $ownPayload = collect($events)->firstWhere('id', $own->id);
        $this->assertSame([2, 1], [$ownPayload['total_count'], $ownPayload['checked_in_count']]);
    }

    public function test_admin_sees_every_active_event(): void
    {
        $admin = $this->makeUser(['is_admin' => true]);
        $this->makeEvent($this->makeUser());
        $this->makeEvent($this->makeUser(), 'completed');

        Sanctum::actingAs($admin);

        $this->assertCount(1, $this->getJson('/api/v1/events')->json('events'));
    }

    public function test_verify_accepts_full_id_short_id_lowercase_and_links(): void
    {
        $user = $this->makeUser();
        $event = $this->makeEvent($user);
        [$guest, $invitation] = $this->makeGuest($event, 'pending', 150000, 200000);
        $short = substr($guest->unique_id, strlen("G{$event->id}-"));

        Sanctum::actingAs($user);

        foreach ([$guest->unique_id, strtolower($short), " {$short} ", "https://nialike.co.tz/invitation/{$guest->unique_id}", "https://nialike.co.tz/invitation/%7B%7B1%7D%7D{$guest->unique_id}"] as $code) {
            $this->postJson("/api/v1/events/{$event->id}/verify", ['code' => $code])
                ->assertOk()
                ->assertJsonPath('status', 'valid')
                ->assertJsonPath('guest.invitation_id', $invitation->id)
                ->assertJsonPath('guest.card_type', 'double')
                ->assertJsonPath('guest.people', 2)
                ->assertJsonPath('guest.balance', 50000);
        }

        $this->postJson("/api/v1/events/{$event->id}/verify", ['code' => 'NOPE1234'])
            ->assertNotFound()->assertJsonPath('status', 'not_found');
    }

    public function test_guest_from_another_event_is_not_found(): void
    {
        $user = $this->makeUser();
        $event = $this->makeEvent($user);
        [$guest] = $this->makeGuest($this->makeEvent($user));

        Sanctum::actingAs($user);

        $this->postJson("/api/v1/events/{$event->id}/verify", ['code' => $guest->unique_id])->assertNotFound();
    }

    public function test_check_in_marks_attended_once(): void
    {
        $user = $this->makeUser();
        $event = $this->makeEvent($user);
        [$guest, $invitation] = $this->makeGuest($event);

        Sanctum::actingAs($user);

        $this->postJson("/api/v1/events/{$event->id}/check-in", ['invitation_id' => $invitation->id])
            ->assertOk()->assertJsonPath('status', 'checked_in')->assertJsonPath('stats.checked_in', 1);

        $this->assertSame('attended', $invitation->fresh()->attendance_status);
        $this->assertDatabaseHas('activity_logs', ['event_id' => $event->id, 'user_id' => $user->id, 'action' => 'guest_checked_in']);

        $this->postJson("/api/v1/events/{$event->id}/check-in", ['invitation_id' => $invitation->id])
            ->assertStatus(409)->assertJsonPath('status', 'already_checked_in');
        $this->postJson("/api/v1/events/{$event->id}/verify", ['code' => $guest->unique_id])
            ->assertOk()->assertJsonPath('status', 'already_checked_in');

        $this->getJson("/api/v1/events/{$event->id}")
            ->assertOk()->assertJsonPath('recent_check_ins.0.unique_id', $guest->unique_id);
    }

    public function test_unassigned_users_and_inactive_events_are_refused(): void
    {
        $user = $this->makeUser();
        $foreign = $this->makeEvent($this->makeUser());
        $draft = $this->makeEvent($user, 'draft');
        [, $invitation] = $this->makeGuest($foreign);

        Sanctum::actingAs($user);

        $this->postJson("/api/v1/events/{$foreign->id}/check-in", ['invitation_id' => $invitation->id])->assertForbidden();
        $this->postJson("/api/v1/events/{$draft->id}/verify", ['code' => 'X'])->assertForbidden();
        $this->assertSame('pending', $invitation->fresh()->attendance_status);
    }

    private function makeUser(array $attributes = []): User
    {
        return User::create(array_merge([
            'name' => 'Scanner',
            'email' => 'scan-'.uniqid().'@example.com',
            'password' => bcrypt('password123'),
        ], $attributes));
    }

    private function makeEvent(User $owner, string $status = 'active'): Event
    {
        return Event::create([
            'user_id' => $owner->id,
            'name' => 'Wedding',
            'slug' => 'wedding-'.uniqid(),
            'event_date' => now()->addWeek()->toDateString(),
            'location' => 'Dar es Salaam',
            'status' => $status,
        ]);
    }

    private function makeGuest(Event $event, string $attendance = 'pending', float $paid = 80000, float $pledged = 80000): array
    {
        $guest = Guest::create([
            'event_id' => $event->id,
            'full_name' => 'Guest '.uniqid(),
            'phone_number' => '0712345678',
            'paid_amount' => $paid,
            'amount_contributed' => $pledged,
        ]);

        $invitation = Invitation::create([
            'event_id' => $event->id,
            'guest_id' => $guest->id,
            'qr_code_data' => $guest->unique_id,
            'attendance_status' => $attendance,
            'checked_in_at' => $attendance === 'attended' ? now() : null,
        ]);

        return [$guest, $invitation];
    }
}
