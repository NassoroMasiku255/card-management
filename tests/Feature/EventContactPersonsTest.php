<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\Guest;
use App\Models\Invitation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EventContactPersonsTest extends TestCase
{
    use RefreshDatabase;

    public function test_event_contacts_can_be_saved_and_are_shown_on_the_guest_page(): void
    {
        [$user, $event, $invitation] = $this->makeInvitation();

        $this->actingAs($user)->get(route('events.edit', $event))
            ->assertOk()
            ->assertSee('Contact Persons')
            ->assertSee('name="contact_2_phone"', false);

        $this->actingAs($user)->put(route('events.update', $event), $this->eventFields($event) + [
            'contact_1_name' => 'Asha Mussa',
            'contact_1_phone' => '0712 345 678',
            'contact_2_name' => '',
            'contact_2_phone' => '+254 711 222333',
        ])->assertSessionHasNoErrors()->assertRedirect(route('events.show', $event));

        $this->get(route('invitation.public', $invitation->qr_code_data))
            ->assertOk()
            ->assertSee('Need help?')
            ->assertSee('Asha Mussa')
            ->assertSee('0712 345 678')
            ->assertSee('href="tel:+255712345678"', false)
            ->assertSee('href="https://wa.me/255712345678"', false)
            ->assertSee('Contact person')
            ->assertSee('href="https://wa.me/254711222333"', false);

        $this->actingAs($user)->put(route('events.update', $event), $this->eventFields($event) + [
            'contact_1_name' => '', 'contact_1_phone' => '', 'contact_2_name' => '', 'contact_2_phone' => '',
        ])->assertSessionHasNoErrors();

        $this->assertNull($event->fresh()->contact_1_phone);
        $this->get(route('invitation.public', $invitation->qr_code_data))->assertOk()->assertDontSee('Need help?');
    }

    public function test_new_events_can_have_contacts_and_bad_phone_numbers_are_rejected(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get(route('events.create'))->assertOk()->assertSee('name="contact_1_name"', false);

        $this->actingAs($user)->post(route('events.store'), [
            'name' => 'Harusi',
            'event_date' => now()->addMonth()->toDateString(),
            'location' => 'Dar es Salaam',
            'card_template' => 'elegant',
            'contact_1_name' => 'Juma',
            'contact_1_phone' => '0755 000 111',
        ])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('events', ['name' => 'Harusi', 'contact_1_name' => 'Juma', 'contact_1_phone' => '0755 000 111']);

        $event = Event::where('name', 'Harusi')->first();
        $this->actingAs($user)->put(route('events.update', $event), $this->eventFields($event) + [
            'contact_1_phone' => 'call me',
        ])->assertSessionHasErrors('contact_1_phone');
    }

    private function eventFields(Event $event): array
    {
        return [
            'name' => $event->name,
            'event_date' => $event->event_date->toDateString(),
            'location' => $event->location,
            'card_template' => 'elegant',
            'status' => 'active',
        ];
    }

    private function makeInvitation(): array
    {
        $user = User::factory()->create();
        $event = Event::create([
            'user_id' => $user->id,
            'name' => 'Wedding',
            'event_date' => now()->addMonth()->toDateString(),
            'location' => 'Dar es Salaam',
            'card_template' => 'elegant',
            'status' => 'active',
        ]);
        $guest = Guest::create(['event_id' => $event->id, 'full_name' => 'Jane Doe', 'phone_number' => '0712000000']);
        $invitation = Invitation::create(['event_id' => $event->id, 'guest_id' => $guest->id, 'qr_code_data' => $guest->unique_id]);

        return [$user, $event, $invitation];
    }
}
