<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\Guest;
use App\Models\SmsMessage;
use App\Models\User;
use App\Models\WhatsAppMessage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class LegalAndAccountDeletionTest extends TestCase
{
    use RefreshDatabase;

    public function test_legal_and_public_deletion_pages_are_available(): void
    {
        $this->get('/terms')->assertOk()->assertSee('Terms of Service');
        $this->get('/privacy-policy')->assertOk()->assertSee('Privacy Policy');
        $this->get('/account-deletion')->assertOk()->assertSee('Request account deletion');
    }

    public function test_public_account_deletion_request_is_recorded_for_review(): void
    {
        $this->post('/account-deletion', [
            'account_identifier' => '0712345678',
            'account_name' => 'Test User',
            'confirm_request' => '1',
        ])->assertRedirect('/account-deletion');

        $this->assertDatabaseHas('account_deletion_requests', [
            'account_identifier' => '0712345678',
            'account_name' => 'Test User',
            'status' => 'pending',
        ]);
    }

    public function test_authenticated_user_can_delete_account_after_password_confirmation(): void
    {
        $user = User::factory()->create([
            'email' => 'delete-me@example.com',
            'password' => Hash::make('correct-password'),
        ]);
        $token = $user->createToken('test-device')->plainTextToken;

        $this->withToken($token)
            ->postJson('/api/v1/account/delete', ['current_password' => 'wrong-password'])
            ->assertUnprocessable();
        $this->assertDatabaseHas('users', ['id' => $user->id]);

        $this->withToken($token)
            ->postJson('/api/v1/account/delete', ['current_password' => 'correct-password'])
            ->assertOk();
        $this->assertDatabaseMissing('users', ['id' => $user->id]);
    }

    public function test_account_deletion_removes_owned_event_guest_and_message_data(): void
    {
        $user = User::factory()->create(['password' => Hash::make('correct-password')]);
        $event = Event::create([
            'user_id' => $user->id,
            'name' => 'Private event',
            'event_date' => now()->toDateString(),
            'location' => 'Dar es Salaam',
        ]);
        $guest = Guest::create([
            'event_id' => $event->id,
            'full_name' => 'Guest Name',
            'phone_number' => '255712345678',
        ]);
        WhatsAppMessage::create([
            'event_id' => $event->id,
            'guest_id' => $guest->id,
            'message_type' => 'invitation',
            'to_phone' => $guest->phone_number,
            'status' => 'sent',
        ]);
        SmsMessage::create([
            'event_id' => $event->id,
            'guest_id' => $guest->id,
            'message_type' => 'invitation',
            'to_phone' => $guest->phone_number,
            'text' => 'Invitation',
            'reference' => 'delete-test-'.uniqid(),
            'status' => 'sent',
        ]);
        $token = $user->createToken('test-device')->plainTextToken;

        $this->withToken($token)
            ->postJson('/api/v1/account/delete', ['current_password' => 'correct-password'])
            ->assertOk();

        $this->assertDatabaseMissing('users', ['id' => $user->id]);
        $this->assertDatabaseMissing('events', ['id' => $event->id]);
        $this->assertDatabaseMissing('guests', ['id' => $guest->id]);
        $this->assertDatabaseMissing('whatsapp_messages', ['event_id' => $event->id]);
        $this->assertDatabaseMissing('sms_messages', ['event_id' => $event->id]);
    }

    public function test_registration_requires_terms_acceptance(): void
    {
        $this->postJson('/api/v1/register', [
            'name' => 'No Consent',
            'phone_number' => '0712345678',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ])->assertUnprocessable()->assertJsonValidationErrors('accepted_terms');
    }

    public function test_web_profile_deletion_requires_password_and_keeps_shared_events(): void
    {
        $user = User::factory()->create(['password' => Hash::make('correct-password')]);
        $owner = User::factory()->create();
        $own = Event::create(['user_id' => $user->id, 'name' => 'Own', 'event_date' => now()->toDateString(), 'location' => 'Dar']);
        $shared = Event::create(['user_id' => $owner->id, 'name' => 'Shared', 'event_date' => now()->toDateString(), 'location' => 'Dar']);
        $shared->users()->attach($user->id);

        $this->actingAs($user)->get('/profile')->assertOk()->assertSee('Delete Account');
        $this->delete('/profile', ['current_password' => 'wrong'])->assertSessionHasErrors('current_password');
        $this->assertDatabaseHas('users', ['id' => $user->id]);

        $this->delete('/profile', ['current_password' => 'correct-password'])->assertRedirect(route('login'));
        $this->assertGuest();
        $this->assertDatabaseMissing('users', ['id' => $user->id]);
        $this->assertDatabaseMissing('events', ['id' => $own->id]);
        $this->assertDatabaseHas('events', ['id' => $shared->id]);
    }

    public function test_admin_can_review_and_fulfill_deletion_request_but_others_cannot(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $user = User::factory()->create(['is_admin' => false]);
        $deletionRequest = \App\Models\AccountDeletionRequest::create([
            'requester_user_id' => $user->id,
            'account_identifier' => $user->email,
            'account_name' => $user->name,
        ]);

        $this->actingAs($user)->get('/admin/account-deletion-requests')->assertForbidden();
        $this->actingAs($admin)->get('/admin/account-deletion-requests')->assertOk();
        $this->post("/admin/account-deletion-requests/{$deletionRequest->id}/fulfill")->assertRedirect();
        $this->assertDatabaseMissing('users', ['id' => $user->id]);
        $this->assertDatabaseHas('account_deletion_requests', ['id' => $deletionRequest->id, 'status' => 'fulfilled']);
    }

    public function test_landing_and_register_pages_link_to_legal_pages(): void
    {
        $this->get('/')->assertOk()->assertSee('/terms')->assertSee('/privacy-policy');
        $this->get('/register')->assertOk()->assertSee('/terms');
    }
}
