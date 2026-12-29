<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\User;
use App\Models\WhatsAppTemplate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class MobileFullAppApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_register_update_profile_and_load_dashboard(): void
    {
        $register = $this->postJson('/api/v1/register', [
            'name' => 'Amina Hassan',
            'phone_number' => '0712345678',
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'accepted_terms' => true,
        ])->assertCreated();

        $token = $register->json('token');
        $this->assertNotEmpty($token);
        $this->assertSame('255712345678', $register->json('user.phone_number'));

        $this->withToken($token)
            ->putJson('/api/v1/profile', [
                'name' => 'Amina H. Juma',
                'phone_number' => '+255712345678',
                'email' => 'amina@example.com',
            ])
            ->assertOk()
            ->assertJsonPath('user.name', 'Amina H. Juma')
            ->assertJsonPath('user.email', 'amina@example.com');

        $this->withToken($token)
            ->getJson('/api/v1/dashboard')
            ->assertOk()
            ->assertJsonStructure(['user', 'stats', 'upcoming_events', 'recent_activity']);
    }

    public function test_user_can_manage_events_guests_payments_budget_and_reports(): void
    {
        $user = User::create([
            'name' => 'Host User',
            'phone_number' => '255755111222',
            'email' => 'host@example.com',
            'password' => bcrypt('password123'),
        ]);
        $token = $user->createToken('test')->plainTextToken;

        // Create event
        $eventRes = $this->withToken($token)
            ->postJson('/api/v1/app/events', [
                'name' => 'Juma & Neema Wedding',
                'event_date' => now()->addDays(20)->toDateString(),
                'location' => 'Dar es Salaam',
                'hall' => 'Mlimani City',
                'single_card_minimum' => 50000,
                'double_card_minimum' => 100000,
            ])
            ->assertCreated();

        $eventId = $eventRes->json('event.id');

        // Add payment method
        $this->withToken($token)
            ->postJson("/api/v1/app/events/{$eventId}/payment-methods", [
                'payment_name' => 'M-Pesa',
                'payment_number' => '0755111222',
                'account_holder' => 'Host User',
            ])
            ->assertCreated();

        // Add guest
        $guestRes = $this->withToken($token)
            ->postJson("/api/v1/app/events/{$eventId}/guests", [
                'full_name' => 'Salim Bakari',
                'phone_number' => '0712000999',
                'amount_contributed' => 100000,
                'paid_amount' => 50000,
                'category' => 'Family',
            ])
            ->assertCreated();

        $guestId = $guestRes->json('guest.id');

        // Record payment
        $this->withToken($token)
            ->postJson("/api/v1/app/events/{$eventId}/guests/{$guestId}/payments", [
                'amount' => 50000,
                'method' => 'mobile_money',
                'reference' => 'MPESA123',
            ])
            ->assertCreated()
            ->assertJsonPath('guest.paid_amount', 100000);

        // Add budget item
        $this->withToken($token)
            ->postJson("/api/v1/app/events/{$eventId}/budget", [
                'category' => 'Venue',
                'service_name' => 'Hall Booking',
                'vendor_name' => 'Mlimani City',
                'total_price' => 5000000,
                'paid_amount' => 2000000,
            ])
            ->assertCreated();

        // Verify budget, payment report, message report, and buy messages info
        $this->withToken($token)
            ->getJson("/api/v1/app/events/{$eventId}/budget")
            ->assertOk()
            ->assertJsonPath('summary.total_budget', 5000000);

        $this->withToken($token)
            ->getJson("/api/v1/app/events/{$eventId}/report")
            ->assertOk()
            ->assertJsonPath('summary.total_paid', 100000);

        $this->withToken($token)
            ->getJson("/api/v1/app/events/{$eventId}/messages-report")
            ->assertOk()
            ->assertJsonStructure(['whatsapp', 'sms', 'messages']);

        $this->withToken($token)
            ->postJson("/api/v1/app/events/{$eventId}/messages/buy", [
                'channel' => 'whatsapp',
                'quantity' => 100,
                'network' => 'mpesa',
                'phone_number' => '0755111222',
            ])
            ->assertOk()
            ->assertJsonPath('coming_soon', true);
    }

    public function test_messaging_respects_event_permissions_and_sends_when_permitted(): void
    {
        config([
            'services.whatsapp.access_token' => 'test-token',
            'services.whatsapp.phone_number_id' => '123456',
            'services.whatsapp.api_url' => 'https://graph.facebook.com/v17.0',
        ]);

        Http::fake([
            'graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.app1']]], 200),
        ]);

        $owner = User::create([
            'name' => 'Owner',
            'phone_number' => '255755111000',
            'password' => bcrypt('password123'),
        ]);
        $restrictedManager = User::create([
            'name' => 'Manager',
            'phone_number' => '255755111001',
            'password' => bcrypt('password123'),
        ]);

        $event = Event::create([
            'user_id' => $owner->id,
            'name' => 'Permission Test Event',
            'slug' => 'perm-test-'.uniqid(),
            'event_date' => now()->addDays(15)->toDateString(),
            'location' => 'Arusha',
            'status' => 'active',
        ]);
        $event->adjustMessageBalance(Event::CHANNEL_WHATSAPP, 10, $owner->id);
        $event->adjustMessageBalance(Event::CHANNEL_SMS, 10, $owner->id);
        $event->users()->sync([
            $owner->id => ['can_send_whatsapp' => true, 'can_send_sms' => true],
            $restrictedManager->id => ['can_send_whatsapp' => false, 'can_send_sms' => false],
        ]);

        $guest = $event->guests()->create([
            'full_name' => 'Test Guest',
            'phone_number' => '0712345678',
            'amount_contributed' => 100000,
            'paid_amount' => 20000,
        ]);

        WhatsAppTemplate::create([
            'name' => 'reminder_sw',
            'language' => 'sw',
            'category' => 'UTILITY',
            'status' => 'APPROVED',
            'body_text' => 'Habari {{1}} {{2}} {{3}} {{4}}',
        ]);

        // Manager without permission is blocked with 403
        $managerToken = $restrictedManager->createToken('mgr')->plainTextToken;
        $this->withToken($managerToken)
            ->postJson("/api/v1/app/events/{$event->id}/guests/{$guest->id}/send-message", [
                'channel' => 'whatsapp',
                'template_name' => 'reminder_sw',
            ])
            ->assertForbidden();

        // Owner with permission succeeds
        $this->app['auth']->forgetGuards();
        $ownerToken = $owner->createToken('owner')->plainTextToken;
        $this->withToken($ownerToken)
            ->postJson("/api/v1/app/events/{$event->id}/guests/{$guest->id}/send-message", [
                'channel' => 'whatsapp',
                'template_name' => 'reminder_sw',
            ])
            ->assertOk()
            ->assertJsonPath('success', true);
    }
}
