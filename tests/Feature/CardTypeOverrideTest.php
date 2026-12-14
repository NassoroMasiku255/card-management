<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\Guest;
use App\Models\Invitation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CardTypeOverrideTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
    }

    public function test_card_type_can_be_changed_before_upload_and_is_stamped_on_the_card(): void
    {
        [$user, $event, $guest, $invitation] = $this->makeInvitation(80000);

        $this->actingAs($user)->postJson(route('events.invitations.card-type', [$event, $invitation]), ['card_type' => 'double'])
            ->assertOk()
            ->assertJsonPath('invitation.card_type', 'double')
            ->assertJsonPath('invitation.card_type_mode', 'double');

        $this->assertSame('double', $invitation->refresh()->card_type_override);
        $this->assertDatabaseHas('activity_logs', ['event_id' => $event->id, 'action' => 'card_type_changed']);

        $this->actingAs($user)->post(
            route('events.invitations.upload-card', [$event, $invitation]),
            ['card_image' => UploadedFile::fake()->image('card.jpg', 600, 900)],
            ['Accept' => 'application/json']
        )->assertOk()->assertJsonPath('invitation.card_type', 'double');

        $this->assertSame('double', $invitation->refresh()->card_stamped_type);

        $this->get(route('invitation.public', $guest->unique_id))->assertOk()->assertSee('Couple Card');
        $this->actingAs($user)->get(route('events.invitations.index', $event))
            ->assertOk()
            ->assertSee('Single (by payment)')
            ->assertSee('<option value="double" selected', false);
    }

    public function test_upload_form_card_type_is_used_for_the_stamp(): void
    {
        [$user, $event, , $invitation] = $this->makeInvitation(150000);

        $this->actingAs($user)->post(
            route('events.invitations.upload-card', [$event, $invitation]),
            ['card_image' => UploadedFile::fake()->image('card.jpg', 600, 900), 'card_type' => 'single'],
            ['Accept' => 'application/json']
        )->assertOk()->assertJsonPath('invitation.card_type_mode', 'single');

        $invitation->refresh();
        $this->assertSame('single', $invitation->card_type_override);
        $this->assertSame('single', $invitation->card_stamped_type);
    }

    public function test_changing_type_after_upload_restamps_and_auto_follows_payment_again(): void
    {
        [$user, $event, $guest, $invitation] = $this->makeInvitation(80000);

        $this->actingAs($user)->post(
            route('events.invitations.upload-card', [$event, $invitation]),
            ['card_image' => UploadedFile::fake()->image('card.jpg', 600, 900)],
            ['Accept' => 'application/json']
        )->assertOk();

        $singleCard = $invitation->refresh()->card_image_path;

        $this->actingAs($user)->postJson(route('events.invitations.card-type', [$event, $invitation]), ['card_type' => 'double'])->assertOk();
        $invitation->refresh();
        $this->assertSame('double', $invitation->card_stamped_type);
        Storage::disk('public')->assertMissing($singleCard);

        $guest->update(['paid_amount' => 50000]);
        $this->assertSame('double', $invitation->fresh()->card_stamped_type);

        $this->actingAs($user)->postJson(route('events.invitations.card-type', [$event, $invitation]), ['card_type' => 'auto'])
            ->assertOk()
            ->assertJsonPath('invitation.card_type', 'single')
            ->assertJsonPath('invitation.card_type_mode', 'auto');

        $invitation->refresh();
        $this->assertNull($invitation->card_type_override);
        $this->assertSame('single', $invitation->card_stamped_type);
    }

    public function test_scanners_report_the_chosen_card_type(): void
    {
        [$user, $event, $guest, $invitation] = $this->makeInvitation(80000);
        $invitation->update(['card_type_override' => 'double']);

        $this->actingAs($user)->postJson(route('events.scanner.verify', $event), ['qr_code' => $guest->unique_id])
            ->assertOk()
            ->assertJsonPath('guest.card_type', 'double');

        $token = $user->createToken('test', ['scanner'])->plainTextToken;
        $this->withToken($token)->postJson("/api/v1/events/{$event->id}/verify", ['code' => $guest->unique_id])
            ->assertOk()
            ->assertJsonPath('guest.card_type', 'double')
            ->assertJsonPath('guest.people', 2);
    }

    public function test_web_scanner_keeps_the_guest_card_type_unless_one_is_chosen(): void
    {
        [$user, $event, $guest, $invitation] = $this->makeInvitation(0);
        $guest->update(['card_type' => 'double']);

        $this->actingAs($user)->postJson(route('events.scanner.verify', $event), ['qr_code' => $guest->unique_id])
            ->assertOk()
            ->assertJsonPath('guest.card_type', 'double');

        $invitation->update(['card_type_override' => 'single']);

        $this->actingAs($user)->postJson(route('events.scanner.verify', $event), ['qr_code' => $guest->unique_id])
            ->assertOk()
            ->assertJsonPath('guest.card_type', 'single');
    }

    public function test_upload_with_by_payment_type_leaves_existing_invitations_untouched(): void
    {
        [$user, $event, , $invitation] = $this->makeInvitation(150000);
        $this->actingAs($user)->post(
            route('events.invitations.upload-card', [$event, $invitation]),
            ['card_image' => UploadedFile::fake()->image('card.jpg', 600, 900), 'card_type' => 'auto'],
            ['Accept' => 'application/json']
        )->assertOk()->assertJsonPath('invitation.card_type_mode', 'auto');

        $invitation->refresh();
        $this->assertNull($invitation->card_type_override);
        $this->assertSame('double', $invitation->card_stamped_type);
    }

    public function test_card_type_rejects_bad_values_and_other_events(): void
    {
        [$user, $event, , $invitation] = $this->makeInvitation(80000);
        [, $otherEvent] = $this->makeInvitation(80000, $user);

        $this->actingAs($user)->postJson(route('events.invitations.card-type', [$event, $invitation]), ['card_type' => 'triple'])
            ->assertUnprocessable();

        $this->actingAs($user)->postJson(route('events.invitations.card-type', [$otherEvent, $invitation]), ['card_type' => 'double'])
            ->assertNotFound();

        $stranger = User::create(['name' => 'Other', 'email' => 'other@example.com', 'password' => bcrypt('password123')]);
        $this->actingAs($stranger)->postJson(route('events.invitations.card-type', [$event, $invitation]), ['card_type' => 'double'])
            ->assertForbidden();

        $this->assertNull($invitation->refresh()->card_type_override);
    }

    private function makeInvitation(float $paid, ?User $user = null): array
    {
        $user ??= User::create([
            'name' => 'Host',
            'email' => 'host-'.uniqid().'@example.com',
            'password' => bcrypt('password123'),
        ]);

        $event = Event::create([
            'user_id' => $user->id,
            'name' => 'Wedding',
            'slug' => 'wedding-'.uniqid(),
            'event_date' => now()->addMonth()->toDateString(),
            'location' => 'Dar es Salaam',
            'status' => 'active',
        ]);

        $guest = Guest::create([
            'event_id' => $event->id,
            'full_name' => 'Jane Doe',
            'phone_number' => '0712345678',
            'paid_amount' => $paid,
        ]);

        $invitation = Invitation::create([
            'event_id' => $event->id,
            'guest_id' => $guest->id,
            'qr_code_data' => $guest->unique_id,
        ]);

        return [$user, $event, $guest, $invitation];
    }
}
