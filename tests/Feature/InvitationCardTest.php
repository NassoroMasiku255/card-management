<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\Guest;
use App\Models\Invitation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class InvitationCardTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');

        config([
            'services.whatsapp.api_url' => 'https://graph.facebook.com/v25.0',
            'services.whatsapp.phone_number_id' => '123456',
            'services.whatsapp.access_token' => 'test-token',
            'services.whatsapp.template_name' => 'wedding_invitation',
            'services.whatsapp.template_language' => 'en_US',
            'services.whatsapp.default_image_url' => 'https://example.com/default.jpg',
        ]);
    }

    public function test_guest_card_is_uploaded_and_used_as_the_whatsapp_header(): void
    {
        Http::fake([
            'graph.facebook.com/*' => Http::response([
                'messaging_product' => 'whatsapp',
                'messages' => [['id' => 'wamid.card']],
            ]),
        ]);

        [$user, $event, $guest, $invitation] = $this->makeInvitation();

        $response = $this->actingAs($user)->post(
            route('events.invitations.send', [$event, $invitation]),
            ['card_image' => UploadedFile::fake()->image('guest-card.jpg', 800, 1200)],
            ['Accept' => 'application/json']
        );

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('invitation.send_status', 'sent')
            ->assertJsonPath('invitation.whatsapp_status.label', 'Accepted');

        $invitation->refresh();

        $this->assertNotNull($invitation->card_image_path);
        Storage::disk('public')->assertExists($invitation->card_image_path);
        $this->assertSame(asset('storage/'.$invitation->card_image_path), $invitation->card_image_url);

        Http::assertSent(function ($request) use ($invitation) {
            $components = $request->data()['template']['components'];

            return $components[0]['type'] === 'header'
                && $components[0]['parameters'][0]['image']['link'] === asset('storage/'.$invitation->card_image_path);
        });
    }

    public function test_uploads_go_to_s3_when_uploads_disk_is_s3(): void
    {
        config(['filesystems.uploads' => 's3']);
        Storage::fake('s3');
        Http::fake([
            'graph.facebook.com/*' => Http::response(['messaging_product' => 'whatsapp', 'messages' => [['id' => 'wamid.s3-card']]]),
        ]);

        [$user, $event, , $invitation] = $this->makeInvitation();
        $invitation->update(['card_image_path' => 'invitation-cards/'.$event->id.'/old.jpg']);
        Storage::disk('s3')->put('invitation-cards/'.$event->id.'/old.jpg', 'old');

        $this->actingAs($user)->post(
            route('events.invitations.send', [$event, $invitation]),
            ['card_image' => UploadedFile::fake()->image('guest-card.jpg', 800, 1200)],
            ['Accept' => 'application/json']
        )->assertOk()->assertJsonPath('success', true);

        $invitation->refresh();
        $url = Storage::disk('s3')->url($invitation->card_image_path);

        Storage::disk('s3')->assertExists($invitation->card_image_path);
        Storage::disk('s3')->assertMissing('invitation-cards/'.$event->id.'/old.jpg');
        Storage::disk('public')->assertMissing($invitation->card_image_path);
        $this->assertSame($url, $invitation->card_image_url);
        Http::assertSent(fn ($request) => $request->data()['template']['components'][0]['parameters'][0]['image']['link'] === $url);

        $event->update(['cover_image' => 'events/covers/cover.jpg']);
        $this->assertSame(Storage::disk('s3')->url('events/covers/cover.jpg'), $event->cover_image_url);
    }

    public function test_copy_command_moves_existing_uploads_to_the_new_disk(): void
    {
        Storage::fake('s3');
        [, $event, , $invitation] = $this->makeInvitation();
        $event->update(['cover_image' => 'events/covers/cover.jpg']);
        $invitation->update(['card_image_path' => 'invitation-cards/'.$event->id.'/card.jpg']);
        Storage::disk('public')->put('events/covers/cover.jpg', 'cover');
        Storage::disk('public')->put('invitation-cards/'.$event->id.'/card.jpg', 'card');

        $this->artisan('uploads:copy')->assertFailed();

        config(['filesystems.uploads' => 's3']);
        $this->artisan('uploads:copy')
            ->expectsOutputToContain('Copied 2, already on [s3] 0, missing on [public] 0.')
            ->assertSuccessful();
        $this->artisan('uploads:copy')
            ->expectsOutputToContain('Copied 0, already on [s3] 2')
            ->assertSuccessful();

        $this->assertSame('cover', Storage::disk('s3')->get('events/covers/cover.jpg'));
        $this->assertSame('card', Storage::disk('s3')->get('invitation-cards/'.$event->id.'/card.jpg'));
    }

    public function test_pending_endpoint_lists_every_pending_invitation_with_its_card_state(): void
    {
        [$user, $event, $guest, $invitation] = $this->makeInvitation('Zulu Guest');

        $invitation->update(['card_image_path' => 'invitation-cards/'.$event->id.'/zulu.jpg']);

        $alpha = Guest::create([
            'event_id' => $event->id,
            'full_name' => 'Alpha Guest',
            'phone_number' => '0767654321',
            'paid_amount' => 100000,
        ]);

        Invitation::create([
            'event_id' => $event->id,
            'guest_id' => $alpha->id,
            'qr_code_data' => $alpha->unique_id,
        ]);

        $sentGuest = Guest::create([
            'event_id' => $event->id,
            'full_name' => 'Middle Guest',
            'phone_number' => '0755123456',
            'paid_amount' => 100000,
        ]);

        Invitation::create([
            'event_id' => $event->id,
            'guest_id' => $sentGuest->id,
            'qr_code_data' => $sentGuest->unique_id,
            'send_status' => 'sent',
        ]);

        $this->actingAs($user)
            ->getJson(route('events.invitations.pending', $event))
            ->assertOk()
            ->assertJsonCount(2, 'invitations')
            ->assertJsonPath('invitations.0.guest_name', 'Alpha Guest')
            ->assertJsonPath('invitations.1.guest_name', 'Zulu Guest')
            ->assertJsonPath('invitations.1.card_image_url', asset('storage/invitation-cards/'.$event->id.'/zulu.jpg'));
    }

    public function test_invitation_page_has_card_upload_and_message_preview_controls(): void
    {
        [$user, $event] = $this->makeInvitation();

        $this->actingAs($user)
            ->get(route('events.invitations.index', $event))
            ->assertOk()
            ->assertSee('Upload Card')
            ->assertSee('upload-card-btn', false)
            ->assertSee('uploadCardModal', false)
            ->assertSee('Invitation card image')
            ->assertSee('WhatsApp message preview')
            ->assertSee('prepare-invitation-btn', false)
            ->assertSee('Send All Pending');
    }

    public function test_user_can_upload_card_image_directly_for_guest_invitation(): void
    {
        [$user, $event, $guest, $invitation] = $this->makeInvitation();

        $response = $this->actingAs($user)->post(
            route('events.invitations.upload-card', [$event, $invitation]),
            ['card_image' => UploadedFile::fake()->image('custom-card.png', 900, 1200)],
            ['Accept' => 'application/json']
        );

        $invitation->refresh();

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('card_image_url', $invitation->card_image_url)
            ->assertJsonPath('invitation.card_image_url', $invitation->card_image_url);

        $this->assertNotNull($invitation->card_image_path);
        Storage::disk('public')->assertExists($invitation->card_image_path);
        $this->assertSame(asset('storage/'.$invitation->card_image_path), $invitation->card_image_url);
    }

    public function test_uploading_new_card_image_overrides_previous_image(): void
    {
        [$user, $event, $guest, $invitation] = $this->makeInvitation();

        // Upload first card
        $this->actingAs($user)->post(
            route('events.invitations.upload-card', [$event, $invitation]),
            ['card_image' => UploadedFile::fake()->image('card1.png', 900, 1200)],
            ['Accept' => 'application/json']
        )->assertOk();

        $invitation->refresh();
        $firstPath = $invitation->card_image_path;
        Storage::disk('public')->assertExists($firstPath);

        // Upload second card (override)
        $this->actingAs($user)->post(
            route('events.invitations.upload-card', [$event, $invitation]),
            ['card_image' => UploadedFile::fake()->image('card2.jpg', 900, 1200)],
            ['Accept' => 'application/json']
        )->assertOk();

        $invitation->refresh();
        $secondPath = $invitation->card_image_path;

        $this->assertNotEquals($firstPath, $secondPath);
        Storage::disk('public')->assertMissing($firstPath);
        Storage::disk('public')->assertExists($secondPath);
    }

    public function test_card_view_and_download_function_uses_uploaded_card_image(): void
    {
        [$user, $event, $guest, $invitation] = $this->makeInvitation('Michael Scott');

        // Without uploaded card, renders template
        $response1 = $this->actingAs($user)->get(route('events.invitations.card', [$event, $guest]));
        $response1->assertOk()
            ->assertSee('Download PNG')
            ->assertSee('Michael Scott')
            ->assertSee('id="qr-code"', false);

        // Upload custom card
        $this->actingAs($user)->post(
            route('events.invitations.upload-card', [$event, $invitation]),
            ['card_image' => UploadedFile::fake()->image('scott-card.png', 800, 1200)],
            ['Accept' => 'application/json']
        )->assertOk();

        $invitation->refresh();

        // With uploaded card, renders uploaded card image and download card button
        $response2 = $this->actingAs($user)->get(route('events.invitations.card', [$event, $guest]));
        $response2->assertOk()
            ->assertSee('Download Card')
            ->assertSee($invitation->card_image_url, false)
            ->assertSee('alt="Invitation Card - Michael Scott"', false);

        // Public card endpoint also serves uploaded card
        $publicCardResponse = $this->get(route('invitation.public.card', $invitation->qr_code_data));
        $publicCardResponse->assertOk()
            ->assertSee('Download Card')
            ->assertSee($invitation->card_image_url, false);
    }

    private function makeInvitation(string $guestName = 'Jane Doe'): array
    {
        $user = User::create([
            'name' => 'Host',
            'email' => 'host-'.uniqid().'@example.com',
            'password' => bcrypt('password123'),
            'can_send_whatsapp' => true,
        ]);

        $event = Event::create([
            'user_id' => $user->id,
            'name' => 'Wedding',
            'slug' => 'wedding-'.uniqid(),
            'event_date' => now()->addMonth()->toDateString(),
            'location' => 'Dar es Salaam',
        ]);
        $this->fundEvent($event);

        $guest = Guest::create([
            'event_id' => $event->id,
            'full_name' => $guestName,
            'phone_number' => '0712345678',
            'paid_amount' => 100000,
        ]);

        $invitation = Invitation::create([
            'event_id' => $event->id,
            'guest_id' => $guest->id,
            'qr_code_data' => $guest->unique_id,
        ]);

        return [$user, $event, $guest, $invitation];
    }
}
