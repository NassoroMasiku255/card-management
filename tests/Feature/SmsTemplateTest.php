<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\Guest;
use App\Models\Invitation;
use App\Models\SmsMessage;
use App\Models\SmsTemplate;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SmsTemplateTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.swalasms.api_url' => 'https://api.swalasms.com/v1/sms/messages',
            'services.swalasms.token' => 'test-swala-token',
            'services.swalasms.sender_id' => 'Hamasika',
        ]);
    }

    public function test_default_sms_templates_are_seeded_in_database(): void
    {
        $this->assertDatabaseHas('sms_templates', [
            'name' => 'default_reminder',
            'message_type' => SmsTemplate::TYPE_REMINDER,
            'is_default' => true,
            'is_active' => true,
        ]);

        $this->assertDatabaseHas('sms_templates', [
            'name' => 'default_invitation',
            'message_type' => SmsTemplate::TYPE_INVITATION,
            'is_default' => true,
            'is_active' => true,
        ]);

        $this->assertDatabaseHas('sms_templates', [
            'name' => 'default_event_thank_you',
            'message_type' => SmsTemplate::TYPE_EVENT_THANK_YOU,
            'is_default' => true,
            'is_active' => true,
        ]);
    }

    public function test_admin_can_create_edit_and_delete_sms_templates(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);

        $this->actingAs($admin)
            ->get(route('admin.sms-templates.index'))
            ->assertOk()
            ->assertSee('Payment Reminder (Default)')
            ->assertSee('Event Invitation (Default)');

        // Create
        $this->actingAs($admin)
            ->post(route('admin.sms-templates.store'), [
                'label' => 'Dress Code Notice',
                'message_type' => SmsTemplate::TYPE_CUSTOM,
                'body' => 'Habari {guest_name}, dress code ya {event_name} ni White & Gold tarehe {event_date}.',
                'is_default' => '1',
                'is_active' => '1',
            ])
            ->assertRedirect(route('admin.sms-templates.index'));

        $template = SmsTemplate::where('label', 'Dress Code Notice')->firstOrFail();
        $this->assertSame('dress_code_notice', $template->name);
        $this->assertTrue($template->is_default);

        // Update
        $this->actingAs($admin)
            ->put(route('admin.sms-templates.update', $template), [
                'label' => 'Dress Code Updated',
                'name' => 'dress_code_updated',
                'message_type' => SmsTemplate::TYPE_CUSTOM,
                'body' => 'Mpendwa {guest_name}, kumbuka dress code ya {event_name}.',
                'is_default' => '0',
                'is_active' => '1',
            ])
            ->assertRedirect(route('admin.sms-templates.index'));

        $template->refresh();
        $this->assertSame('Dress Code Updated', $template->label);
        $this->assertSame('dress_code_updated', $template->name);
        $this->assertFalse($template->is_default);

        // Delete
        $this->actingAs($admin)
            ->delete(route('admin.sms-templates.destroy', $template))
            ->assertRedirect(route('admin.sms-templates.index'));

        $this->assertDatabaseMissing('sms_templates', ['id' => $template->id]);
    }

    public function test_non_admin_cannot_manage_sms_templates(): void
    {
        $user = User::factory()->create(['is_admin' => false]);

        $this->actingAs($user)
            ->get(route('admin.sms-templates.index'))
            ->assertForbidden();

        $this->actingAs($user)
            ->post(route('admin.sms-templates.store'), [
                'label' => 'Unauthorized Template',
                'message_type' => SmsTemplate::TYPE_CUSTOM,
                'body' => 'Hi {guest_name}',
            ])
            ->assertForbidden();
    }

    public function test_editing_default_reminder_template_updates_sent_sms_text(): void
    {
        Http::fake(['api.swalasms.com/*' => Http::response(['success' => true, 'data' => ['uid' => 'swala-tpl-1']], 202)]);

        $admin = User::factory()->create(['is_admin' => true, 'can_send_whatsapp' => true]);
        [$event, $guest] = $this->makeEventWithGuest($admin);

        $reminderTemplate = SmsTemplate::where('name', 'default_reminder')->firstOrFail();
        $reminderTemplate->update([
            'body' => 'CUSTOM REMINDER: Hi {guest_name}, balance TZS {balance} for {event_name} before {event_date}.',
        ]);

        $this->actingAs($admin)
            ->postJson(route('events.guests.send-message', [$event, $guest]), [
                'channel' => 'sms',
                'message_type' => 'reminder',
            ])
            ->assertOk();

        $sms = SmsMessage::firstOrFail();
        $this->assertSame($reminderTemplate->id, $sms->sms_template_id);
        $this->assertSame('Payment Reminder (Default)', $sms->template_name);
        $this->assertSame(
            'CUSTOM REMINDER: Hi Jane Doe, balance TZS 50,000 for Wedding before 10/12/2026.',
            $sms->text
        );
    }

    public function test_user_can_send_custom_sms_using_newly_created_database_template(): void
    {
        Http::fake(['api.swalasms.com/*' => Http::response(['success' => true, 'data' => ['uid' => 'swala-custom-1']], 202)]);

        $admin = User::factory()->create(['is_admin' => true, 'can_send_whatsapp' => true]);
        [$event, $guest] = $this->makeEventWithGuest($admin);

        $customTemplate = SmsTemplate::create([
            'name' => 'venue_change',
            'label' => 'Venue Change Alert',
            'message_type' => SmsTemplate::TYPE_CUSTOM,
            'body' => 'Habari {guest_name}, ukumbi wa {event_name} ni {location} saa {event_time}.',
            'is_default' => true,
            'is_active' => true,
            'created_by' => $admin->id,
        ]);

        $this->actingAs($admin)
            ->postJson(route('events.guests.send-message', [$event, $guest]), [
                'channel' => 'sms',
                'message_type' => 'custom',
                'sms_template_id' => $customTemplate->id,
            ])
            ->assertOk()
            ->assertJsonPath('success', true);

        $sms = SmsMessage::firstOrFail();
        $this->assertSame('custom', $sms->message_type);
        $this->assertSame($customTemplate->id, $sms->sms_template_id);
        $this->assertSame('Venue Change Alert', $sms->template_name);
        $this->assertSame(
            'Habari Jane Doe, ukumbi wa Wedding ni City Hall, Kariakoo, Dar es Salaam saa 17:00.',
            $sms->text
        );
    }

    private function makeEventWithGuest(User $owner): array
    {
        $event = Event::create([
            'user_id' => $owner->id,
            'name' => 'Wedding',
            'event_date' => '2026-12-10',
            'event_time' => '17:00',
            'location' => 'Kariakoo',
            'hall' => 'City Hall',
        ]);
        $this->fundEvent($event);

        $guest = Guest::create([
            'event_id' => $event->id,
            'unique_id' => 'G1-TPL12345',
            'full_name' => 'Jane Doe',
            'phone_number' => '0712345678',
            'amount_contributed' => 200000,
            'paid_amount' => 150000,
        ]);

        Invitation::create([
            'event_id' => $event->id,
            'guest_id' => $guest->id,
            'qr_code_data' => $guest->unique_id,
        ]);

        return [$event, $guest];
    }
}
