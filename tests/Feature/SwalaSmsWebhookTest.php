<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\Guest;
use App\Models\Invitation;
use App\Models\SmsMessage;
use App\Models\User;
use App\Models\WebhookLog;
use App\Models\WhatsAppMessage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class SwalaSmsWebhookTest extends TestCase
{
    use RefreshDatabase;

    private const UID = '9757991f-0000-4000-9000-000000000001';

    private const OTHER_UID = '9757991f-0000-4000-9000-000000000002';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.swalasms.webhook_secret' => 'swala-secret',
            'services.swalasms.api_url' => 'https://api.swalasms.com/v1/sms/messages',
            'services.swalasms.token' => 'test-token',
        ]);
    }

    public function test_delivered_webhook_updates_only_the_message_with_that_id(): void
    {
        [, $event, $guest] = $this->makeGuest();
        $message = $this->makeSms($event, $guest, self::UID);
        $newer = $this->makeSms($event, $guest, self::OTHER_UID);

        $this->postSigned($this->payload())->assertOk()->assertJsonPath('status', 'received');

        $message->refresh();
        $this->assertSame('delivered', $message->status);
        $this->assertSame('2026-08-30 06:15:00', $message->delivered_at->format('Y-m-d H:i:s'));
        $this->assertSame('sent', $newer->fresh()->status);

        $log = WebhookLog::sole();
        $this->assertSame('sms_status', $log->event_type);
        $this->assertSame($event->id, $log->event_id);
        $this->assertSame($guest->id, $log->guest_id);
        $this->assertTrue($log->processed);
    }

    public function test_failed_webhook_shows_failed_with_the_reason_on_every_page(): void
    {
        [$user, $event, $guest] = $this->makeGuest();
        $message = $this->makeSms($event, $guest, self::UID);

        $this->postSigned($this->payload(['event' => 'sms.failed', 'status' => 'failed', 'error' => 'Handset is switched off', 'delivered_at' => null]))->assertOk();

        $message->refresh();
        $this->assertSame('failed', $message->status);
        $this->assertSame('Failed', $message->simple_status_label);
        $this->assertNotNull($message->failed_at);

        foreach (['events.guests.index', 'events.invitations.index', 'events.messages.report'] as $route) {
            $this->actingAs($user)->get(route($route, $event))->assertOk()->assertSee('Handset is switched off');
        }
    }

    public function test_each_channel_shows_its_own_status_and_the_reason_only_on_hover(): void
    {
        [$user, $event, $guest, $invitation] = $this->makeGuest();
        $this->makeSms($event, $guest, self::UID)->applyDeliveryStatus('delivered');
        WhatsAppMessage::create([
            'event_id' => $event->id, 'guest_id' => $guest->id, 'invitation_id' => $invitation->id,
            'message_type' => 'event_thank_you', 'to_phone' => '255712345678', 'status' => 'failed', 'error_code' => '131026',
        ]);

        $this->actingAs($user)->get(route('events.guests.index', $event))->assertOk()
            ->assertSee('data-tip="Number not on WhatsApp or cannot receive this"', false)
            ->assertDontSee('>Number not on WhatsApp or cannot receive this<', false)
            ->assertSee('<span class="badge bg-emerald-100 text-emerald-700">Delivered</span>', false);

        $this->actingAs($user)->get(route('events.invitations.index', $event))->assertOk()
            ->assertSee('<span class="badge bg-emerald-100 text-emerald-700">Delivered</span>', false);
    }

    public function test_repeated_and_late_reports_do_not_undo_a_delivery(): void
    {
        [, $event, $guest] = $this->makeGuest();
        $message = $this->makeSms($event, $guest, self::UID);
        $failed = $this->payload(['event' => 'sms.failed', 'status' => 'failed', 'error' => 'Expired', 'delivered_at' => null]);

        $this->postSigned($failed)->assertOk();
        $this->postSigned($this->payload())->assertOk();
        $this->postSigned($this->payload(['delivered_at' => '2026-09-01T09:15:00+03:00']))->assertOk();
        $this->postSigned($failed)->assertOk();

        $message->refresh();
        $this->assertSame('delivered', $message->status);
        $this->assertNull($message->error_message);
        $this->assertNull($message->failed_at);
        $this->assertSame('2026-08-30 06:15:00', $message->delivered_at->format('Y-m-d H:i:s'));
    }

    public function test_calls_without_a_valid_signature_are_rejected(): void
    {
        [, $event, $guest] = $this->makeGuest();
        $message = $this->makeSms($event, $guest, self::UID);

        $this->postJson('/webhook/sms', $this->payload())->assertUnauthorized();
        $this->postJson('/webhook/sms', $this->payload(), ['X-SwalaSMS-Signature' => 'wrong'])->assertUnauthorized();

        config(['services.swalasms.webhook_secret' => null]);
        $this->postSigned($this->payload())->assertStatus(503);

        $this->assertSame('sent', $message->fresh()->status);
        $this->assertDatabaseCount('webhook_logs', 0);
    }

    public function test_unknown_messages_and_other_events_are_acknowledged_and_logged(): void
    {
        $this->postSigned($this->payload())->assertOk()->assertJsonPath('status', 'ignored');
        $this->postSigned(['event' => 'wallet.topup.completed', 'units' => 5000])->assertOk()->assertJsonPath('status', 'ignored');
        $this->postSigned(['event' => ['x'], 'message_id' => ['y']])->assertOk();

        $this->assertSame(3, WebhookLog::where('processed', false)->count());
    }

    public function test_sync_command_updates_sms_whose_webhook_was_missed(): void
    {
        [, $event, $guest] = $this->makeGuest();
        $old = $this->makeSms($event, $guest, self::UID, now()->subHour());
        $this->makeSms($event, $guest, self::OTHER_UID, now());

        Http::fake(['api.swalasms.com/v1/sms/messages/'.self::UID => Http::response(['success' => true, 'data' => [
            'status' => 'failed', 'delivered_at' => null, 'failure_reason' => 'Number is not reachable',
        ]])]);

        $this->artisan('sms:sync-statuses')->assertSuccessful();

        Http::assertSentCount(1);
        $this->assertSame('failed', $old->fresh()->status);
        $this->assertSame('Number is not reachable', $old->fresh()->failure_reason);
    }

    public function test_sync_command_stops_when_the_key_is_refused(): void
    {
        [, $event, $guest] = $this->makeGuest();
        $message = $this->makeSms($event, $guest, self::UID, now()->subHour());
        Http::fake(['*' => Http::response(['success' => false, 'message' => 'Unauthorized API key.'], 401)]);

        $this->artisan('sms:sync-statuses')->assertFailed();

        $this->assertSame('sent', $message->fresh()->status);
    }

    public function test_failed_whatsapp_webhook_shows_failed_with_a_short_reason(): void
    {
        config(['services.whatsapp.app_secret' => null]);
        [$user, $event, $guest, $invitation] = $this->makeGuest();
        $invitation->update(['send_status' => 'sent']);
        $message = WhatsAppMessage::create([
            'event_id' => $event->id, 'guest_id' => $guest->id, 'invitation_id' => $invitation->id,
            'message_type' => 'invitation', 'to_phone' => '255712345678',
            'whatsapp_message_id' => 'wamid.FAIL', 'status' => 'accepted',
        ]);

        $this->postJson('/webhook/whatsapp', [
            'object' => 'whatsapp_business_account',
            'entry' => [['changes' => [['value' => ['statuses' => [[
                'id' => 'wamid.FAIL', 'status' => 'failed', 'recipient_id' => '255712345678',
                'errors' => [['code' => 131026, 'title' => 'Message undeliverable', 'message' => 'Message undeliverable']],
            ]]]]]]],
        ])->assertOk();

        $this->assertSame('failed', $message->fresh()->status);
        $this->assertSame('failed', $invitation->fresh()->send_status);

        foreach (['events.guests.index', 'events.invitations.index', 'events.messages.report'] as $route) {
            $this->actingAs($user)->get(route($route, $event))->assertOk()
                ->assertSee('Number not on WhatsApp or cannot receive this');
        }

        $guests = fn (string $status) => $this->actingAs($user)
            ->get(route('events.guests.index', ['event' => $event, 'message_status' => $status]))
            ->viewData('guests')->total();
        $this->assertSame(1, $guests('failed'));
        $this->assertSame(0, $guests('pending'));
    }

    public function test_unlisted_and_missing_errors_still_give_a_reason(): void
    {
        $long = new WhatsAppMessage(['status' => 'failed', 'error_code' => '999999', 'error_message' => str_repeat('long text ', 30)]);
        $this->assertLessThanOrEqual(83, mb_strlen($long->failure_reason));
        $this->assertSame('No reason given by the provider', (new WhatsAppMessage(['status' => 'failed']))->failure_reason);
        $this->assertNull((new WhatsAppMessage(['status' => 'delivered', 'error_message' => 'old']))->failure_reason);
    }

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'event' => 'sms.delivered',
            'message_id' => self::UID,
            'to' => '+255712345678',
            'status' => 'delivered',
            'sender_id' => 'MYBRAND',
            'error' => null,
            'delivered_at' => '2026-08-30T09:15:00+03:00',
            'timestamp' => 1788069700,
        ], $overrides);
    }

    private function postSigned(array $payload): TestResponse
    {
        $body = json_encode($payload);

        return $this->call('POST', '/webhook/sms', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_SWALASMS_SIGNATURE' => hash_hmac('sha256', $body, 'swala-secret'),
        ], $body);
    }

    private function makeSms(Event $event, Guest $guest, string $uid, $sentAt = null): SmsMessage
    {
        return SmsMessage::create([
            'event_id' => $event->id, 'guest_id' => $guest->id, 'invitation_id' => $guest->invitation?->id,
            'message_type' => 'invitation', 'to_phone' => '255712345678', 'text' => 'Hi',
            'reference' => 'ref-'.$uid, 'provider_message_id' => $uid, 'status' => 'sent', 'sent_at' => $sentAt ?? now(),
        ]);
    }

    private function makeGuest(): array
    {
        $user = User::factory()->create(['can_send_whatsapp' => true]);
        $event = Event::create([
            'user_id' => $user->id, 'name' => 'Wedding', 'event_date' => now()->addMonth()->toDateString(),
            'event_time' => '17:00', 'location' => 'Kariakoo', 'hall' => 'City Hall',
        ]);
        $guest = Guest::create([
            'event_id' => $event->id, 'unique_id' => 'G1-ABC12345', 'full_name' => 'Jane Doe',
            'phone_number' => '0712345678', 'amount_contributed' => 200000, 'paid_amount' => 200000,
        ]);
        $invitation = Invitation::create([
            'event_id' => $event->id, 'guest_id' => $guest->id, 'qr_code_data' => $guest->unique_id,
        ]);

        return [$user, $event, $guest, $invitation];
    }
}
