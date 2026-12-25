<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\Guest;
use App\Models\User;
use App\Models\WebhookLog;
use App\Models\WhatsAppMessage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class WebhookChatsTest extends TestCase
{
    use RefreshDatabase;

    public function test_text_image_and_document_replies_are_on_the_chat_page_only(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        [$guest, $image, $document] = $this->seedChat();

        $this->actingAs($admin)->get(route('webhook-logs.index'))
            ->assertOk()
            ->assertSee('Delivered status')
            ->assertDontSee('Text: Tutafika wawili')
            ->assertDontSee('Image message')
            ->assertDontSee('Document message')
            ->assertSee('Chats');

        $this->actingAs($admin)->get(route('webhook-logs.chats'))
            ->assertOk()
            ->assertSee('Jane Doe')
            ->assertSee('Select a chat');

        $this->actingAs($admin)->get(route('webhook-logs.chats', ['phone' => '255712000000']))
            ->assertOk()
            ->assertSeeInOrder(['Invitation sent', 'Tutafika wawili', 'Our gift', 'receipt.pdf'])
            ->assertSee(route('webhook-logs.media', $image), false)
            ->assertSee(route('webhook-logs.media', [$document, 'download' => 1]), false)
            ->assertSee('Asante sana')
            ->assertDontSee('Delivered status');

        $this->actingAs($admin)->get(route('webhook-logs.chats', ['search' => 'nobody']))
            ->assertOk()
            ->assertSee('No chats match your search');
    }

    public function test_media_is_fetched_from_whatsapp_for_admins_only(): void
    {
        config(['services.whatsapp.api_url' => 'https://graph.test/v1', 'services.whatsapp.access_token' => 'token']);
        Http::fake([
            'graph.test/v1/media-doc' => Http::response(['url' => 'https://files.test/doc', 'mime_type' => 'application/pdf']),
            'files.test/doc' => Http::response('%PDF-1.4 test'),
            'graph.test/v1/media-img' => Http::response(['error' => 'gone'], 404),
        ]);
        [, $image, $document] = $this->seedChat();

        $this->actingAs(User::factory()->create())->get(route('webhook-logs.media', $document))->assertForbidden();

        $admin = User::factory()->create(['is_admin' => true]);
        $this->actingAs($admin)->get(route('webhook-logs.media', [$document, 'download' => 1]))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')
            ->assertHeader('Content-Disposition', 'attachment; filename="receipt.pdf"');
        $this->actingAs($admin)->get(route('webhook-logs.media', $image))->assertNotFound();

        $text = WebhookLog::where('event_type', 'message_reply')->first();
        $this->actingAs($admin)->get(route('webhook-logs.media', $text))->assertNotFound();
    }

    private function seedChat(): array
    {
        $owner = User::factory()->create();
        $event = Event::create([
            'user_id' => $owner->id, 'name' => 'Wedding', 'event_date' => now()->addMonth()->toDateString(),
            'location' => 'Dar', 'card_template' => 'elegant', 'status' => 'active',
        ]);
        $guest = Guest::create(['event_id' => $event->id, 'full_name' => 'Jane Doe', 'phone_number' => '0712000000']);
        $base = ['event_id' => $event->id, 'guest_id' => $guest->id, 'direction' => 'incoming', 'method' => 'POST', 'source_phone' => '255712000000'];

        WhatsAppMessage::create(['event_id' => $event->id, 'guest_id' => $guest->id, 'message_type' => 'invitation', 'to_phone' => '255712000000',
            'template_name' => 'wedding_invitation', 'status' => 'read', 'payload' => ['type' => 'template']])->forceFill(['created_at' => now()->subMinutes(10)])->save();
        WebhookLog::create($base + ['event_type' => 'message_reply', 'summary' => 'Text: Tutafika wawili', 'parsed_data' => ['type' => 'text', 'text' => ['body' => 'Tutafika wawili']]])
            ->forceFill(['created_at' => now()->subMinutes(8)])->save();
        $image = WebhookLog::create($base + ['event_type' => 'message_image', 'summary' => 'Image message', 'parsed_data' => ['type' => 'image', 'image' => ['id' => 'media-img', 'mime_type' => 'image/jpeg', 'caption' => 'Our gift']]]);
        $image->forceFill(['created_at' => now()->subMinutes(6)])->save();
        $document = WebhookLog::create($base + ['event_type' => 'message_document', 'summary' => 'Document message', 'parsed_data' => ['type' => 'document', 'document' => ['id' => 'media-doc', 'mime_type' => 'application/pdf', 'filename' => 'receipt.pdf']]]);
        $document->forceFill(['created_at' => now()->subMinutes(4)])->save();
        WhatsAppMessage::create(['event_id' => $event->id, 'guest_id' => $guest->id, 'message_type' => 'invitation', 'to_phone' => '255712000000',
            'status' => 'delivered', 'payload' => ['type' => 'text', 'text' => ['body' => 'Asante sana']]]);
        WebhookLog::create(['direction' => 'incoming', 'method' => 'POST', 'event_type' => 'message_status', 'summary' => 'Delivered status', 'source_phone' => '255712000000']);

        return [$guest, $image, $document];
    }
}
