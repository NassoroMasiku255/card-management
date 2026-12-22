<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\Guest;
use App\Models\Invitation;
use App\Models\SmsMessage;
use App\Models\User;
use App\Models\WhatsAppMessage;
use App\Models\WhatsAppTemplate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class EventClosingThankYouTest extends TestCase
{
    use RefreshDatabase;

    public function test_closing_page_lists_invited_guests_and_synced_templates(): void
    {
        [$owner, $event] = $this->makeEvent();

        WhatsAppTemplate::create([
            'name' => 'event_asante_sw',
            'language' => 'sw',
            'status' => 'APPROVED',
        ]);

        $invited = $this->makeGuest($event, 'Amina Invited', '0712000001', sendStatus: 'delivered');
        $uninvited = $this->makeGuest($event, 'Pending Guest', '0712000002', sendStatus: 'pending');

        $this->actingAs($owner)->get(route('events.closing.index', $event))
            ->assertOk()
            ->assertSee('Amina Invited')
            ->assertDontSee('Pending Guest')
            ->assertSee('event_asante_sw (sw)');
    }

    public function test_send_one_by_one_whatsapp_thank_you_uses_selected_template_and_language(): void
    {
        [$owner, $event] = $this->makeEvent();
        $event->adjustMessageBalance(Event::CHANNEL_WHATSAPP, 5, $owner->id);

        WhatsAppTemplate::create([
            'name' => 'event_thanks_special',
            'language' => 'sw',
            'status' => 'APPROVED',
        ]);

        $guest = $this->makeGuest($event, 'Juma Bakari', '0712111222', sendStatus: 'sent');

        Http::fake([
            '*' => Http::response(['messages' => [['id' => 'wamid.thanks1']]], 200),
        ]);
        config([
            'services.whatsapp.phone_number_id' => '123456',
            'services.whatsapp.access_token' => 'test-token',
        ]);

        $this->actingAs($owner)->postJson(route('events.closing.thank-you.whatsapp', [$event, $guest]), [
            'template_name' => 'event_thanks_special',
            'template_language' => 'sw',
        ])->assertOk()->assertJsonPath('success', true);

        Http::assertSent(function ($request) use ($event) {
            $body = $request->data();

            return data_get($body, 'template.name') === 'event_thanks_special'
                && data_get($body, 'template.language.code') === 'sw'
                && data_get($body, 'template.components.0.parameters.0.text') === 'Juma Bakari'
                && data_get($body, 'template.components.0.parameters.1.text') === $event->name;
        });

        $this->assertDatabaseHas('whatsapp_messages', [
            'event_id' => $event->id,
            'guest_id' => $guest->id,
            'message_type' => 'event_thank_you',
            'template_name' => 'event_thanks_special',
            'language_code' => 'sw',
        ]);
        $this->assertSame(4, $event->fresh()->whatsapp_balance);
    }

    public function test_send_one_by_one_swala_sms_thank_you_sends_plain_gsm_message(): void
    {
        [$owner, $event] = $this->makeEvent();
        $event->adjustMessageBalance(Event::CHANNEL_SMS, 5, $owner->id);

        $guest = $this->makeGuest($event, 'Neema Salim', '0712333444', sendStatus: 'delivered');

        Http::fake([
            '*' => Http::response(['success' => true, 'data' => ['uid' => 'sms-thanks-1']], 200),
        ]);
        config([
            'services.swalasms.api_url' => 'https://sms.example/send',
            'services.swalasms.token' => 'swala-token',
            'services.swalasms.sender_id' => 'Hamasika',
        ]);

        $this->actingAs($owner)->postJson(route('events.closing.thank-you.sms', [$event, $guest]))
            ->assertOk()
            ->assertJsonPath('success', true);

        Http::assertSent(function ($request) use ($event) {
            $body = $request->data();
            $text = (string) ($body['message'] ?? '');

            return ($body['sender_id'] ?? '') === 'Hamasika'
                && ($body['recipient'] ?? '') === '+255712333444'
                && str_contains($text, 'Mpendwa Neema Salim')
                && str_contains($text, $event->name)
                && str_contains($text, '+255750960863')
                && str_contains($text, '+255679038385');
        });

        $this->assertDatabaseHas('sms_messages', [
            'event_id' => $event->id,
            'guest_id' => $guest->id,
            'message_type' => 'event_thank_you',
            'status' => 'sent',
        ]);
        $this->assertSame(4, $event->fresh()->sms_balance);
    }

    public function test_send_all_sends_to_unsent_invited_guests_and_skips_already_thanked(): void
    {
        [$owner, $event] = $this->makeEvent();
        $event->adjustMessageBalance(Event::CHANNEL_WHATSAPP, 10, $owner->id);
        $event->adjustMessageBalance(Event::CHANNEL_SMS, 10, $owner->id);

        WhatsAppTemplate::create([
            'name' => 'post_event_thanks',
            'language' => 'sw',
            'status' => 'APPROVED',
        ]);

        $g1 = $this->makeGuest($event, 'Guest One', '0712000101', sendStatus: 'delivered');
        $g2 = $this->makeGuest($event, 'Guest Two', '0712000102', sendStatus: 'read');
        $this->makeGuest($event, 'Not Invited', '0712000103', sendStatus: 'pending');

        $seq = 0;
        Http::fake(function () use (&$seq) {
            $seq++;

            return Http::response([
                'messages' => [['id' => "wamid.bulk{$seq}"]],
                'success' => true,
                'data' => ['uid' => "sms-bulk-{$seq}"],
            ], 200);
        });
        config([
            'services.whatsapp.phone_number_id' => '123456',
            'services.whatsapp.access_token' => 'test-token',
            'services.swalasms.api_url' => 'https://sms.example/send',
            'services.swalasms.token' => 'swala-token',
            'services.swalasms.sender_id' => 'Hamasika',
        ]);

        // Bulk WhatsApp sends to 2 invited guests only.
        $this->actingAs($owner)->postJson(route('events.closing.thank-you.send-all', $event), [
            'channel' => 'whatsapp',
            'scope' => 'invited',
            'template_name' => 'post_event_thanks',
            'template_language' => 'sw',
        ])->assertOk()->assertJsonPath('sent', 2)->assertJsonPath('skipped', 0);

        // Running again skips both already-thanked guests.
        $this->actingAs($owner)->postJson(route('events.closing.thank-you.send-all', $event), [
            'channel' => 'whatsapp',
            'scope' => 'invited',
            'template_name' => 'post_event_thanks',
            'template_language' => 'sw',
        ])->assertOk()->assertJsonPath('sent', 0)->assertJsonPath('skipped', 2);

        // Bulk SMS sends to 2 invited guests.
        $this->actingAs($owner)->postJson(route('events.closing.thank-you.send-all', $event), [
            'channel' => 'sms',
            'scope' => 'invited',
        ])->assertOk()->assertJsonPath('sent', 2)->assertJsonPath('skipped', 0);

        $this->assertSame(2, WhatsAppMessage::where('event_id', $event->id)->where('message_type', 'event_thank_you')->count());
        $this->assertSame(2, SmsMessage::where('event_id', $event->id)->where('message_type', 'event_thank_you')->count());
    }

    public function test_event_owner_and_admin_can_close_and_reopen_event_while_manager_is_forbidden(): void
    {
        [$owner, $event] = $this->makeEvent();
        $admin = User::factory()->create(['is_admin' => true]);
        $manager = User::factory()->create(['is_admin' => false]);
        $event->users()->attach($manager->id, ['can_send_whatsapp' => true, 'can_send_sms' => true]);

        // Regular assigned manager cannot close event.
        $this->actingAs($manager)->post(route('events.close', $event))->assertForbidden();
        $this->assertSame('active', $event->fresh()->status);

        // Event owner can close event.
        $this->actingAs($owner)->post(route('events.close', $event))
            ->assertRedirect(route('events.closing.index', $event));
        $this->assertSame('completed', $event->fresh()->status);

        // Admin can reopen event.
        $this->actingAs($admin)->post(route('events.reopen', $event))
            ->assertRedirect(route('events.closing.index', $event));
        $this->assertSame('active', $event->fresh()->status);
    }

    /** @return array{0: User, 1: Event} */
    private function makeEvent(): array
    {
        $owner = User::factory()->create();

        $event = Event::create([
            'user_id' => $owner->id,
            'name' => 'Harusi ya Amina na Juma',
            'event_date' => now()->subDay()->toDateString(),
            'location' => 'Dar es Salaam',
            'card_template' => 'classic',
            'single_card_min_amount' => 70000,
            'double_card_min_amount' => 100000,
            'status' => 'active',
        ]);

        return [$owner, $event];
    }

    private function makeGuest(Event $event, string $name, string $phone, string $sendStatus = 'sent'): Guest
    {
        $guest = Guest::create([
            'event_id' => $event->id,
            'full_name' => $name,
            'phone_number' => $phone,
            'amount_contributed' => 100000,
            'paid_amount' => 100000,
            'card_type' => 'double',
        ]);

        Invitation::create([
            'event_id' => $event->id,
            'guest_id' => $guest->id,
            'qr_code_data' => $guest->unique_id,
            'send_status' => $sendStatus,
        ]);

        return $guest;
    }
}
