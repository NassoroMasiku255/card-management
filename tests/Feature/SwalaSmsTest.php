<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\Guest;
use App\Models\Invitation;
use App\Models\SmsMessage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SwalaSmsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.swalasms.api_url' => 'https://api.swalasms.com/v1/sms/messages',
            'services.swalasms.token' => 'test-swala-token',
            'services.swalasms.sender_id' => 'Hamasika',
            'services.swalasms.reminder_payment_number' => '0712345678',
            'services.swalasms.reminder_payment_name' => 'Jane Doe',
        ]);
    }

    public function test_guest_list_can_send_and_persist_reminder_sms(): void
    {
        Http::fake(['api.swalasms.com/*' => Http::response(['success' => true, 'data' => ['uid' => 'swala-123', 'status' => 'queued']], 202)]);
        [$user, $event, $guest] = $this->makeGuest();

        $this->actingAs($user)
            ->postJson(route('events.guests.send-message', [$event, $guest]), [
                'channel' => 'sms',
                'message_type' => 'reminder',
            ])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('status.state', 'sent')
            ->assertJsonPath('status.message_type', 'Reminder SMS');

        $message = SmsMessage::firstOrFail();
        $this->assertSame('sent', $message->status);
        $this->assertSame('swala-123', $message->provider_message_id);
        $this->assertSame('255712345678', $message->to_phone);
        $this->assertStringContainsString('TZS 200,000', $message->text);
        $this->assertStringContainsString('kwa ajili ya Wedding', $message->text);
        $this->assertStringContainsString('Jane Doe', $message->text);
        $this->assertNotNull($message->sent_at);

        Http::assertSent(fn ($request) => $request->url() === 'https://api.swalasms.com/v1/sms/messages'
            && $request->hasHeader('Authorization', 'Bearer test-swala-token')
            && $request->hasHeader('Idempotency-Key', $message->reference)
            && $request['sender_id'] === 'Hamasika'
            && $request['recipient'] === '+255712345678'
            && $request['message'] === $message->text);
    }

    public function test_reminders_are_not_sent_to_guests_who_have_paid_in_full(): void
    {
        Http::fake();
        [$user, $event, $guest] = $this->makeGuest();
        $guest->update(['paid_amount' => 200000]);

        foreach (['sms', 'whatsapp'] as $channel) {
            $this->actingAs($user)
                ->postJson(route('events.guests.send-message', [$event, $guest]), [
                    'channel' => $channel,
                    'message_type' => 'reminder',
                    'template_name' => 'wedding_reminder',
                ])
                ->assertStatus(422)
                ->assertJsonPath('success', false)
                ->assertJsonPath('reason', 'already_paid');
        }

        Http::assertNothingSent();
        $this->assertDatabaseCount('sms_messages', 0);
        $this->assertDatabaseCount('whatsapp_messages', 0);
        $this->assertSame(100, $event->fresh()->sms_balance);
        $this->assertSame(100, $event->fresh()->whatsapp_balance);
    }

    public function test_guest_list_marks_fully_paid_guests_for_disabled_reminders(): void
    {
        [$user, $event, $guest] = $this->makeGuest();
        $guest->update(['paid_amount' => 200000]);

        $this->actingAs($user)
            ->get(route('events.guests.index', $event))
            ->assertOk()
            ->assertSee('data-fully-paid="1"', false)
            ->assertSee("openSmsModal('{$guest->id}', 'Jane Doe', true)", false);
    }

    public function test_all_event_payment_accounts_are_included_in_the_reminder_sms(): void
    {
        Http::fake(['api.swalasms.com/*' => Http::response(['success' => true, 'data' => ['uid' => 'swala-accepted', 'status' => 'queued']], 202)]);
        config([
            'services.swalasms.reminder_payment_number' => '00000000',
            'services.swalasms.reminder_payment_name' => 'Legacy Global Account',
        ]);
        [$user, $event, $guest] = $this->makeGuest();

        $this->actingAs($user)
            ->post(route('events.payment-methods.store', $event), [
                'payment_name' => 'M-Pesa',
                'payment_number' => '0755000111',
                'account_holder' => 'Jane Doe',
            ])
            ->assertRedirect(route('events.show', $event));

        $this->actingAs($user)
            ->post(route('events.payment-methods.store', $event), [
                'payment_name' => 'CRDB',
                'payment_number' => '0155000222',
                'account_holder' => 'John Doe',
            ])
            ->assertRedirect(route('events.show', $event));

        $this->actingAs($user)
            ->get(route('events.show', $event))
            ->assertOk()
            ->assertSee('M-Pesa')
            ->assertSee('0755000111')
            ->assertSee('Jane Doe')
            ->assertSee('CRDB')
            ->assertSee('0155000222');

        $this->actingAs($user)
            ->postJson(route('events.guests.send-message', [$event, $guest]), [
                'channel' => 'sms',
                'message_type' => 'reminder',
            ])
            ->assertOk();

        $message = SmsMessage::where('message_type', 'reminder')->latest('id')->firstOrFail();
        $this->assertSame(
            "Habari Jane Doe, tunakushukuru kwa ahadi yako ya TZS 200,000 kwa ajili ya Wedding.\n"
                ."Tunakukumbusha kwa upole kutuma mchango wako kabla ya tarehe 10/12/2026.\n\n"
                .'Namba za malipo:' ."\n\n1. M-Pesa: 0755000111 (Jane Doe)\n2. CRDB: 0155000222 (John Doe)\n\n"
                .'Mungu akubariki sana.',
            $message->text
        );
        $this->assertStringNotContainsString('Legacy Global Account', $message->text);
        $this->assertStringNotContainsString('00000000', $message->text);
    }

    public function test_payment_account_removal_is_scoped_to_its_event(): void
    {
        [$user, $event] = $this->makeGuest();
        $paymentMethod = $event->paymentMethods()->create([
            'payment_name' => 'M-Pesa',
            'payment_number' => '0755000111',
            'account_holder' => 'Nassoro Masiku',
        ]);
        $otherEvent = Event::create([
            'user_id' => $user->id,
            'name' => 'Other Event',
            'event_date' => '2026-12-11',
            'location' => 'Kariakoo',
        ]);
        $otherPaymentMethod = $otherEvent->paymentMethods()->create([
            'payment_name' => 'CRDB',
            'payment_number' => '0155000222',
        ]);

        $this->actingAs($user)
            ->delete(route('events.payment-methods.destroy', [$event, $paymentMethod]))
            ->assertRedirect(route('events.show', $event));

        $this->assertDatabaseMissing('event_payment_methods', ['id' => $paymentMethod->id]);

        $this->actingAs($user)
            ->delete(route('events.payment-methods.destroy', [$event, $otherPaymentMethod]))
            ->assertNotFound();

        $this->assertDatabaseHas('event_payment_methods', ['id' => $otherPaymentMethod->id]);
    }

    public function test_invitation_queue_can_send_sms_with_the_public_invitation_link(): void
    {
        Http::fake(['api.swalasms.com/*' => Http::response(['success' => true, 'data' => ['uid' => 'swala-accepted', 'status' => 'queued']], 202)]);
        [$user, $event, $guest, $invitation] = $this->makeGuest();

        $this->actingAs($user)
            ->post(route('events.invitations.send-sms', [$event, $invitation]))
            ->assertRedirect();

        $message = SmsMessage::where('message_type', 'invitation')->firstOrFail();
        $this->assertSame($invitation->id, $message->invitation_id);
        $this->assertStringContainsString($event->name, $message->text);
        $this->assertStringContainsString($guest->unique_id, $message->text);
        $this->assertStringContainsString(route('invitation.public', $invitation->qr_code_data), $message->text);
        $this->assertSame('sent', $message->status);
    }

    public function test_sms_text_is_kept_to_plain_gsm_characters(): void
    {
        Http::fake(['api.swalasms.com/*' => Http::response(['success' => true, 'data' => ['uid' => 'swala-plain', 'status' => 'queued']], 202)]);
        [$user, $event, $guest, $invitation] = $this->makeGuest();
        $guest->update(['full_name' => 'Asha 🌸 O’Neil']);
        $event->update(['name' => 'Harusi – Asha & Juma 💍']);

        $this->actingAs($user)
            ->post(route('events.invitations.send-sms', [$event, $invitation]))
            ->assertRedirect();

        $text = SmsMessage::where('message_type', 'invitation')->firstOrFail()->text;
        $this->assertStringContainsString("Asha O'Neil", $text);
        $this->assertStringContainsString('Harusi - Asha & Juma', $text);
        $this->assertStringContainsString(route('invitation.public', $invitation->qr_code_data), $text);
        $this->assertDoesNotMatchRegularExpression('/[\x{1F000}-\x{1FFFF}\x{2600}-\x{27BF}’–]/u', $text);
        Http::assertSent(fn ($request) => $request['message'] === $text);
    }

    public function test_provider_rejection_is_persisted_as_failed(): void
    {
        Http::fake(['api.swalasms.com/*' => Http::response(['success' => false, 'error_code' => 'INVALID_SENDER', 'message' => 'Invalid sender'], 422)]);
        [$user, $event, $guest] = $this->makeGuest();

        $this->actingAs($user)
            ->postJson(route('events.guests.send-message', [$event, $guest]), [
                'channel' => 'sms',
                'message_type' => 'reminder',
            ])
            ->assertUnprocessable()
            ->assertJsonPath('status.state', 'failed');

        $message = SmsMessage::firstOrFail();
        $this->assertSame('failed', $message->status);
        $this->assertSame('Invalid sender', $message->error_message);
    }

    public function test_sms_sending_requires_the_sms_permission_on_the_event(): void
    {
        Http::fake();
        [$user, $event, $guest, $invitation] = $this->makeGuest();
        $user->events()->updateExistingPivot($event->id, ['can_send_sms' => false]);

        $this->actingAs($user)
            ->postJson(route('events.guests.send-message', [$event, $guest]), [
                'channel' => 'sms',
                'message_type' => 'reminder',
            ])
            ->assertForbidden();

        $this->actingAs($user)
            ->post(route('events.invitations.send-sms', [$event, $invitation]))
            ->assertForbidden();

        Http::assertNothingSent();
        $this->assertDatabaseCount('sms_messages', 0);
    }

    public function test_latest_sms_status_is_visible_on_guest_and_invitation_lists(): void
    {
        [$user, $event, $guest, $invitation] = $this->makeGuest();
        SmsMessage::create([
            'event_id' => $event->id,
            'guest_id' => $guest->id,
            'invitation_id' => $invitation->id,
            'message_type' => 'invitation',
            'to_phone' => $guest->formatted_phone,
            'from_name' => 'HARUSI',
            'text' => 'Invitation text',
            'reference' => 'sms-test-reference',
            'status' => 'sent',
            'status_updated_at' => now(),
            'sent_at' => now(),
        ]);

        $this->actingAs($user)
            ->get(route('events.guests.index', $event))
            ->assertOk()
            ->assertSee('SMS Message')
            ->assertSee('Sent');

        $this->actingAs($user)
            ->get(route('events.invitations.index', $event))
            ->assertOk()
            ->assertSee('SMS Message')
            ->assertSee('Sent')
            ->assertSee('Resend invitation SMS');
    }

    private function makeGuest(): array
    {
        $user = User::factory()->create(['can_send_whatsapp' => true]);
        $event = Event::create([
            'user_id' => $user->id,
            'name' => 'Wedding',
            'event_date' => '2026-12-10',
            'event_time' => '17:00',
            'location' => 'Kariakoo',
            'hall' => 'City Hall',
        ]);
        $this->fundEvent($event);
        $guest = Guest::create([
            'event_id' => $event->id,
            'unique_id' => 'G1-ABC12345',
            'full_name' => 'Jane Doe',
            'phone_number' => '0712345678',
            'amount_contributed' => 200000,
            'paid_amount' => 150000,
        ]);
        $invitation = Invitation::create([
            'event_id' => $event->id,
            'guest_id' => $guest->id,
            'qr_code_data' => $guest->unique_id,
        ]);

        return [$user, $event, $guest, $invitation];
    }
}