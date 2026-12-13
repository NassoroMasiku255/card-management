<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\Guest;
use App\Models\Invitation;
use App\Models\User;
use App\Models\WhatsAppTemplate;
use App\Services\WhatsAppService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PublicInvitationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.whatsapp.api_url' => 'https://graph.facebook.com/v25.0',
            'services.whatsapp.phone_number_id' => '123456',
            'services.whatsapp.access_token' => 'test-token',
            'services.whatsapp.template_name' => 'wedding_invitation',
            'services.whatsapp.template_language' => 'en_US',
            'services.whatsapp.default_image_url' => 'https://example.test/card.jpg',
        ]);
    }

    public function test_public_invitation_page_shows_event_guest_and_card_download_details(): void
    {
        [$event, $guest, $invitation] = $this->makeInvitation();

        $this->get(route('invitation.public', $invitation->qr_code_data))
            ->assertOk()
            ->assertSee($event->name)
            ->assertSee($guest->full_name)
            ->assertSee($guest->unique_id)
            ->assertSee('Download / Print Card')
            ->assertSee('Will you be joining us?')
            ->assertSee('Your QR code')
            ->assertSee('data-qr="'.$invitation->qr_code_data.'"', false);
    }

    public function test_public_card_can_be_opened_and_links_back_to_the_public_invitation(): void
    {
        [$event, $guest, $invitation] = $this->makeInvitation();

        $this->get(route('invitation.public.card', $invitation->qr_code_data))
            ->assertOk()
            ->assertSee('Download PNG')
            ->assertSee($guest->full_name)
            ->assertSee(route('invitation.public', $invitation->qr_code_data));
    }

    public function test_links_with_a_leftover_template_placeholder_still_open_the_invitation(): void
    {
        [$event, $guest, $invitation] = $this->makeInvitation();

        $this->get('/invitation/%7B%7B1%7D%7D'.$invitation->qr_code_data)
            ->assertOk()
            ->assertSee($guest->full_name)
            ->assertSee(route('invitation.public', $invitation->qr_code_data));
    }

    public function test_guest_can_rsvp_from_the_public_invitation_page(): void
    {
        [, , $invitation] = $this->makeInvitation();

        $this->post(route('invitation.public.rsvp', $invitation->qr_code_data), [
            'rsvp_status' => 'attending',
        ])
            ->assertRedirect(route('invitation.public', $invitation->qr_code_data))
            ->assertSessionHas('success');

        $invitation->refresh();

        $this->assertSame('attending', $invitation->rsvp_status);
        $this->assertNotNull($invitation->rsvp_responded_at);
    }

    public function test_public_rsvp_rejects_invalid_statuses(): void
    {
        [, , $invitation] = $this->makeInvitation();

        $this->post(route('invitation.public.rsvp', $invitation->qr_code_data), [
            'rsvp_status' => 'maybe',
        ])->assertSessionHasErrors('rsvp_status');
    }

    public function test_whatsapp_invitation_sends_image_and_body_without_a_link_button(): void
    {
        Http::fake([
            'graph.facebook.com/*' => Http::response([
                'messaging_product' => 'whatsapp',
                'messages' => [['id' => 'wamid.invitation']],
            ]),
        ]);

        [$event, $guest, $invitation] = $this->makeInvitation();

        $this->assertTrue(app(WhatsAppService::class)->sendInvitation($invitation));

        Http::assertSent(function ($request) use ($event, $guest, $invitation) {
            $components = collect($request->data()['template']['components']);
            $body = $components->firstWhere('type', 'body');
            $header = $components->firstWhere('type', 'header');
            $parameters = $body['parameters'] ?? [];

            return count($parameters) === 5
                && $parameters[0]['text'] === $guest->full_name
                && $parameters[1]['text'] === $event->name
                && $parameters[2]['text'] === $event->event_date->format('d-M-Y')
                && $parameters[3]['text'] === 'Main Hall Dar es Salaam'
                && $parameters[4]['text'] === '16:00'
                && $header['parameters'][0]['type'] === 'image'
                && ! $components->contains('type', 'button');
        });
    }

    public function test_invitation_uses_the_selected_templates_actual_body_parameter_count(): void
    {
        Http::fake([
            'graph.facebook.com/*' => Http::response([
                'messaging_product' => 'whatsapp',
                'messages' => [['id' => 'wamid.two-param-template']],
            ]),
        ]);

        WhatsAppTemplate::create([
            'name' => 'nassoro_wedding_sw',
            'language' => 'sw',
            'status' => 'APPROVED',
            'header_type' => 'IMAGE',
            'body_text' => 'Habari {{1}}, mwaliko wako ni {{2}}.',
            'components' => [
                ['type' => 'HEADER', 'format' => 'IMAGE'],
                ['type' => 'BODY', 'text' => 'Habari {{1}}, mwaliko wako ni {{2}}.'],
                ['type' => 'BUTTONS', 'buttons' => [
                    ['type' => 'QUICK_REPLY', 'text' => 'Nitahudhuria'],
                    ['type' => 'QUICK_REPLY', 'text' => 'Sitahudhuria'],
                    ['type' => 'QUICK_REPLY', 'text' => 'View'],
                ]],
            ],
        ]);

        [, $guest, $invitation] = $this->makeInvitation();

        $this->assertTrue(app(WhatsAppService::class)->sendInvitation($invitation, 'nassoro_wedding_sw'));

        Http::assertSent(function ($request) use ($guest, $invitation) {
            $components = collect($request->data()['template']['components']);
            $body = $components->firstWhere('type', 'body');
            $buttons = $components->where('type', 'button')->values();

            return count($body['parameters']) === 2
                && $body['parameters'][0]['text'] === $guest->full_name
                && $body['parameters'][1]['text'] === $invitation->qr_code_data
                && $components->firstWhere('type', 'header')['parameters'][0]['type'] === 'image'
                && $buttons->pluck('sub_type')->unique()->all() === ['quick_reply']
                && $buttons->pluck('index')->all() === ['0', '1', '2']
                && $buttons->pluck('parameters.0.payload')->all() === [
                    'rsvp_yes_'.$invitation->id,
                    'rsvp_no_'.$invitation->id,
                    'view_'.$invitation->id,
                ];
        });
    }

    public function test_invitation_send_uses_the_template_name_selected_in_the_dialog(): void
    {
        Http::fake([
            'graph.facebook.com/*' => Http::response([
                'messaging_product' => 'whatsapp',
                'messages' => [['id' => 'wamid.selected-template']],
            ]),
        ]);

        [$event, , $invitation] = $this->makeInvitation();

        $this->actingAs($event->user)
            ->postJson(route('events.invitations.send', [$event, $invitation]), [
                'template_name' => 'wedding_invitation_premium',
            ])
            ->assertOk()
            ->assertJsonPath('success', true);

        Http::assertSent(function ($request) {
            $components = collect($request->data()['template']['components']);
            $body = $components->firstWhere('type', 'body');

            return $request->data()['template']['name'] === 'wedding_invitation_premium'
                && count($body['parameters'] ?? []) === 5
                && ! $components->contains('sub_type', 'url');
        });
    }

    private function makeInvitation(array $eventAttributes = []): array
    {
        $user = User::create([
            'name' => 'Host',
            'email' => 'host-'.uniqid().'@example.com',
            'password' => bcrypt('password123'),
            'can_send_whatsapp' => true,
        ]);

        $event = Event::create(array_merge([
            'user_id' => $user->id,
            'name' => 'Public Wedding',
            'slug' => 'public-wedding-'.uniqid(),
            'event_date' => now()->addMonth()->toDateString(),
            'event_time' => '16:00',
            'location' => 'Dar es Salaam',
            'hall' => 'Main Hall',
        ], $eventAttributes));
        $this->fundEvent($event);

        $guest = Guest::create([
            'event_id' => $event->id,
            'full_name' => 'Public Guest',
            'phone_number' => '0712345678',
            'amount_contributed' => 100000,
            'paid_amount' => 100000,
            'card_type' => 'double',
        ]);

        $invitation = Invitation::create([
            'event_id' => $event->id,
            'guest_id' => $guest->id,
            'qr_code_data' => $guest->unique_id,
        ]);

        return [$event, $guest, $invitation];
    }
}
