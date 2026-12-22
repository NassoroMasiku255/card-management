<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\Guest;
use App\Models\Invitation;
use App\Models\User;
use chillerlan\QRCode\QRCode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class EventCardTemplatesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
    }

    public function test_uploading_one_event_card_template_propagates_to_single_and_double_eligible_guests(): void
    {
        [$user, $event] = $this->makeEvent();

        $singleGuest = $this->makeGuest($event, 'Amina Hassan', 80000);
        $doubleGuest = $this->makeGuest($event, 'Juma Bakari', 150000);
        $unqualifiedGuest = $this->makeGuest($event, 'Not Paid Yet', 20000);

        $template = $this->makeColoredImage('event-card.png', 600, 900, [20, 90, 180]);

        $this->actingAs($user)->put(route('events.update', $event), [
            'name' => $event->name,
            'event_date' => $event->event_date->format('Y-m-d'),
            'location' => $event->location,
            'card_template' => $event->card_template,
            'card_template_image' => $template,
            'stamp_guest_name_present' => '1',
        ])->assertRedirect(route('events.show', $event));

        $event->refresh();
        $disk = Storage::disk('public');

        $this->assertNotNull($event->card_template_path);
        $disk->assertExists($event->card_template_path);

        $singleInvitation = $singleGuest->invitation->refresh();
        $doubleInvitation = $doubleGuest->invitation->refresh();
        $unqualifiedInvitation = $unqualifiedGuest->invitation->refresh();

        $this->assertSame('single', $singleInvitation->card_stamped_type);
        $this->assertSame($event->card_template_path, $singleInvitation->card_stamped_source);
        $this->assertFalse($singleInvitation->card_stamped_with_name);
        $this->assertSame($singleGuest->unique_id, (string) (new QRCode)->readFromBlob($disk->get($singleInvitation->card_image_path)));

        $this->assertSame('double', $doubleInvitation->card_stamped_type);
        $this->assertSame($event->card_template_path, $doubleInvitation->card_stamped_source);
        $this->assertFalse($doubleInvitation->card_stamped_with_name);
        $this->assertSame($doubleGuest->unique_id, (string) (new QRCode)->readFromBlob($disk->get($doubleInvitation->card_image_path)));

        // Both guests receive the same base event template with their own QR & SINGLE/DOUBLE stamp.
        foreach ([$singleInvitation, $doubleInvitation] as $invitation) {
            $img = imagecreatefromstring($disk->get($invitation->card_image_path));
            $corner = imagecolorsforindex($img, imagecolorat($img, 20, 880));
            $this->assertGreaterThan(150, $corner['blue']);
            $this->assertLessThan(50, $corner['red']);
        }

        // Non-qualifying guest was not stamped.
        $this->assertNull($unqualifiedInvitation->card_image_path);
    }

    public function test_guest_becoming_eligible_and_upgrading_to_double_auto_stamps_from_event_template(): void
    {
        [$user, $event] = $this->makeEvent();

        $this->actingAs($user)->post(route('events.invitations.card-templates', $event), [
            'card_template_image' => $this->makeColoredImage('card.png', 600, 900, [20, 90, 180]),
            'stamp_guest_name_present' => '1',
        ])->assertRedirect();

        $event->refresh();
        $disk = Storage::disk('public');

        // Start unqualified.
        $guest = $this->makeGuest($event, 'Neema Juma', 0);
        $this->assertNull($guest->invitation->refresh()->card_image_path);

        // Pay enough for Single -> automatically stamped as SINGLE from event template.
        $guest->update(['paid_amount' => 75000]);
        $invitation = $guest->invitation->refresh();
        $this->assertNotNull($invitation->card_image_path);
        $this->assertSame('single', $invitation->card_stamped_type);
        $this->assertSame($event->card_template_path, $invitation->card_stamped_source);
        $singleCardPath = $invitation->card_image_path;

        // Upgrade payment to Double -> automatically re-stamped as DOUBLE from event template.
        $guest->update(['paid_amount' => 120000]);
        $invitation->refresh();
        $this->assertSame('double', $invitation->card_stamped_type);
        $this->assertSame($event->card_template_path, $invitation->card_stamped_source);
        $this->assertNotSame($singleCardPath, $invitation->card_image_path);

        // Old guest stamped copy is removed, but the event template remains intact.
        $disk->assertMissing($singleCardPath);
        $disk->assertExists([$event->card_template_path, $invitation->card_image_path]);
    }

    public function test_new_qualifying_guest_is_stamped_automatically_when_created(): void
    {
        [$user, $event] = $this->makeEvent();

        $this->actingAs($user)->post(route('events.invitations.card-templates', $event), [
            'card_template_image' => $this->makeColoredImage('card.png', 600, 900, [20, 90, 180]),
            'stamp_guest_name_present' => '1',
            'stamp_guest_name' => '1',
        ])->assertRedirect();

        $event->refresh();
        $guest = $this->makeGuest($event, 'Salim Mwinyi', 120000);
        $invitation = $guest->invitation->refresh();

        $this->assertNotNull($invitation->card_image_path);
        $this->assertSame('double', $invitation->card_stamped_type);
        $this->assertTrue($invitation->card_stamped_with_name);
        $this->assertSame($event->card_template_path, $invitation->card_stamped_source);
    }

    public function test_stamp_guest_name_toggle_on_invitations_page_stamps_and_unstamps_guest_name(): void
    {
        [$user, $event] = $this->makeEvent();
        $guest = $this->makeGuest($event, 'Asha Mohamed', 150000);

        // First upload template with stamp_guest_name OFF.
        $this->actingAs($user)->post(route('events.invitations.card-templates', $event), [
            'card_template_image' => $this->makeColoredImage('card.png', 600, 900, [240, 240, 240]),
            'stamp_guest_name_present' => '1',
        ])->assertRedirect();

        $invitation = $guest->invitation->refresh();
        $this->assertFalse($invitation->card_stamped_with_name);
        $bandsWithoutName = $this->countTextBandsBelowQr($invitation->card_image_path);
        $this->assertSame(1, $bandsWithoutName); // [DOUBLE] + Guest ID on one line

        // Toggle stamp_guest_name ON from invitations page.
        $this->actingAs($user)->post(route('events.invitations.card-templates', $event), [
            'stamp_guest_name_present' => '1',
            'stamp_guest_name' => '1',
        ])->assertRedirect();

        $invitation->refresh();
        $this->assertTrue($invitation->card_stamped_with_name);
        $bandsWithName = $this->countTextBandsBelowQr($invitation->card_image_path);
        $this->assertGreaterThanOrEqual(2, $bandsWithName); // [DOUBLE + Guest ID] + Guest Name below

        // Updating the guest's name re-stamps their card automatically.
        $beforeRename = $invitation->card_image_path;
        $guest->update(['full_name' => 'Asha Mohamed Ali']);
        $this->assertNotSame($beforeRename, $invitation->refresh()->card_image_path);

        // Toggle stamp_guest_name back OFF.
        $this->actingAs($user)->post(route('events.invitations.card-templates', $event), [
            'stamp_guest_name_present' => '1',
        ])->assertRedirect();

        $invitation->refresh();
        $this->assertFalse($invitation->card_stamped_with_name);
        $this->assertSame(1, $this->countTextBandsBelowQr($invitation->card_image_path));
    }

    public function test_per_invitation_stamp_guest_name_option_works_on_upload_and_send(): void
    {
        [$user, $event] = $this->makeEvent();
        $event->adjustMessageBalance(Event::CHANNEL_WHATSAPP, 5, $user->id);

        $guest = $this->makeGuest($event, 'Grace Mushi', 90000);
        $invitation = $guest->invitation;

        // Upload custom card with stamp_guest_name checked (event default is false).
        $this->actingAs($user)->post(
            route('events.invitations.upload-card', [$event, $invitation]),
            [
                'card_image' => $this->makeColoredImage('custom.png', 600, 900, [240, 240, 240]),
                'stamp_guest_name' => '1',
            ],
            ['Accept' => 'application/json']
        )->assertOk()->assertJsonPath('invitation.stamp_guest_name', true);

        $invitation->refresh();
        $this->assertTrue($invitation->stamp_guest_name);
        $this->assertTrue($invitation->card_stamped_with_name);
        $this->assertGreaterThanOrEqual(2, $this->countTextBandsBelowQr($invitation->card_image_path));

        // Send invitation with stamp_guest_name unchecked -> restamps without name before sending.
        Http::fake([
            '*' => Http::response(['messages' => [['id' => 'wamid.test123']]], 200),
        ]);
        config([
            'services.whatsapp.phone_number_id' => '123456',
            'services.whatsapp.access_token' => 'test-token',
            'services.whatsapp.template_name' => 'wedding_invitation',
        ]);

        $this->actingAs($user)->post(
            route('events.invitations.send', [$event, $invitation]),
            ['stamp_guest_name' => '0'],
            ['Accept' => 'application/json']
        )->assertOk()->assertJsonPath('invitation.stamp_guest_name', false);

        $invitation->refresh();
        $this->assertFalse($invitation->stamp_guest_name);
        $this->assertFalse($invitation->card_stamped_with_name);
        $this->assertSame(1, $this->countTextBandsBelowQr($invitation->card_image_path));
    }

    public function test_replacing_event_template_preserves_custom_guest_cards_and_forbids_strangers(): void
    {
        [$user, $event] = $this->makeEvent();
        $templateGuest = $this->makeGuest($event, 'Template Guest', 80000);
        $customGuest = $this->makeGuest($event, 'VIP Custom Guest', 80000);

        // Upload custom card for VIP guest.
        $this->actingAs($user)->post(
            route('events.invitations.upload-card', [$event, $customGuest->invitation]),
            ['card_image' => UploadedFile::fake()->image('vip.png', 600, 900)],
            ['Accept' => 'application/json']
        )->assertOk();
        $customOriginal = $customGuest->invitation->refresh()->card_original_path;

        // Upload event template -> stamps templateGuest, keeps customGuest's custom original.
        $this->actingAs($user)->post(route('events.invitations.card-templates', $event), [
            'card_template_image' => UploadedFile::fake()->image('card-v1.png', 600, 900),
            'stamp_guest_name_present' => '1',
        ])->assertRedirect();

        $v1Template = $event->refresh()->card_template_path;
        $this->assertSame($v1Template, $templateGuest->invitation->refresh()->card_stamped_source);
        $this->assertSame($customOriginal, $customGuest->invitation->refresh()->card_original_path);

        // Replace event template -> deletes old v1 template and re-stamps templateGuest.
        $this->actingAs($user)->post(route('events.invitations.card-templates', $event), [
            'card_template_image' => UploadedFile::fake()->image('card-v2.png', 600, 900),
            'stamp_guest_name_present' => '1',
        ])->assertRedirect();

        $v2Template = $event->refresh()->card_template_path;
        $this->assertNotSame($v1Template, $v2Template);
        Storage::disk('public')->assertMissing($v1Template);
        Storage::disk('public')->assertExists($v2Template);
        $this->assertSame($v2Template, $templateGuest->invitation->refresh()->card_stamped_source);
        $this->assertSame($customOriginal, $customGuest->invitation->refresh()->card_original_path);

        // Another user cannot modify templates on this event.
        $stranger = User::factory()->create();
        $this->actingAs($stranger)->post(route('events.invitations.card-templates', $event), [
            'stamp_guest_name_present' => '1',
            'stamp_guest_name' => '1',
        ])->assertForbidden();
    }

    public function test_event_owner_and_admin_can_manually_mark_unpaid_guest_eligible_for_invitation(): void
    {
        [$owner, $event] = $this->makeEvent();
        $event->adjustMessageBalance(Event::CHANNEL_WHATSAPP, 5, $owner->id);

        $admin = User::factory()->create(['is_admin' => true]);
        $manager = User::factory()->create(['is_admin' => false]);
        $event->users()->attach($manager->id, ['can_send_whatsapp' => true, 'can_send_sms' => true]);

        // Upload event card template.
        $this->actingAs($owner)->post(route('events.invitations.card-templates', $event), [
            'card_template_image' => $this->makeColoredImage('card.png', 600, 900, [20, 90, 180]),
            'stamp_guest_name_present' => '1',
        ])->assertRedirect();
        $event->refresh();

        $unpaidGuest = $this->makeGuest($event, 'Honored Elder', 0);

        // Initially not eligible -> not shown on invitations page and send is rejected.
        $this->actingAs($owner)->get(route('events.invitations.index', $event))
            ->assertOk()
            ->assertDontSee('Honored Elder');

        $this->actingAs($owner)->post(
            route('events.invitations.send', [$event, $unpaidGuest->invitation]),
            [],
            ['Accept' => 'application/json']
        )->assertStatus(422);

        // Regular assigned manager (not owner, not admin) cannot override eligibility.
        $this->actingAs($manager)->patch(
            route('events.guests.invitation-eligibility', [$event, $unpaidGuest]),
            ['invitation_eligible_override' => '1'],
            ['Accept' => 'application/json']
        )->assertForbidden();

        // Event owner marks unpaid guest as manually eligible -> auto-stamps card & shows in invitations!
        $this->actingAs($owner)->patch(
            route('events.guests.invitation-eligibility', [$event, $unpaidGuest]),
            ['invitation_eligible_override' => '1'],
            ['Accept' => 'application/json']
        )->assertOk()->assertJsonPath('invitation_eligible_override', true)->assertJsonPath('qualifies', true);

        $unpaidGuest->refresh();
        $invitation = $unpaidGuest->invitation->refresh();
        $this->assertTrue($unpaidGuest->invitation_eligible_override);
        $this->assertNotNull($invitation->card_image_path);
        $this->assertSame('single', $invitation->card_stamped_type);
        $this->assertSame($event->card_template_path, $invitation->card_stamped_source);

        // Appears on invitations list and pending endpoint, and can be sent!
        $this->actingAs($owner)->get(route('events.invitations.index', $event))
            ->assertOk()
            ->assertSee('Honored Elder');

        $this->actingAs($owner)->getJson(route('events.invitations.pending', $event))
            ->assertOk()
            ->assertJsonFragment(['guest_name' => 'Honored Elder']);

        Http::fake([
            '*' => Http::response(['messages' => [['id' => 'wamid.override123']]], 200),
        ]);
        config([
            'services.whatsapp.phone_number_id' => '123456',
            'services.whatsapp.access_token' => 'test-token',
            'services.whatsapp.template_name' => 'wedding_invitation',
        ]);

        $this->actingAs($owner)->post(
            route('events.invitations.send', [$event, $invitation]),
            [],
            ['Accept' => 'application/json']
        )->assertOk()->assertJsonPath('success', true);

        // Admin can also turn the manual override back off.
        $this->actingAs($admin)->patch(
            route('events.guests.invitation-eligibility', [$event, $unpaidGuest]),
            ['invitation_eligible_override' => '0'],
            ['Accept' => 'application/json']
        )->assertOk()->assertJsonPath('invitation_eligible_override', false)->assertJsonPath('qualifies', false);

        $this->actingAs($owner)->get(route('events.invitations.index', $event))
            ->assertOk()
            ->assertDontSee('Honored Elder');
    }

    public function test_card_template_upload_rejects_files_over_500_kb(): void
    {
        [$user, $event] = $this->makeEvent();

        $tooLarge = UploadedFile::fake()->image('huge-template.png', 600, 900)->size(550);

        $this->actingAs($user)->post(route('events.invitations.card-templates', $event), [
            'card_template_image' => $tooLarge,
            'stamp_guest_name_present' => '1',
        ])->assertSessionHasErrors('card_template_image');

        $this->assertNull($event->refresh()->card_template_path);
    }

    /** @return array{0: User, 1: Event} */
    private function makeEvent(): array
    {
        $user = User::factory()->create();

        $event = Event::create([
            'user_id' => $user->id,
            'name' => 'Template Wedding',
            'event_date' => now()->addMonth()->toDateString(),
            'location' => 'Dar es Salaam',
            'card_template' => 'classic',
            'single_card_min_amount' => 70000,
            'double_card_min_amount' => 100000,
            'status' => 'active',
        ]);

        return [$user, $event];
    }

    private function makeGuest(Event $event, string $name, float $paid): Guest
    {
        $guest = Guest::create([
            'event_id' => $event->id,
            'full_name' => $name,
            'phone_number' => '0712'.rand(100000, 999999),
            'amount_contributed' => max($paid, 100000),
            'paid_amount' => $paid,
            'card_type' => $paid >= 100000 ? 'double' : 'single',
        ]);

        Invitation::create([
            'event_id' => $event->id,
            'guest_id' => $guest->id,
            'qr_code_data' => $guest->unique_id,
        ]);

        return $guest;
    }

    /** @param array{0:int,1:int,2:int} $rgb */
    private function makeColoredImage(string $name, int $width, int $height, array $rgb): UploadedFile
    {
        $image = imagecreatetruecolor($width, $height);
        $color = imagecolorallocate($image, $rgb[0], $rgb[1], $rgb[2]);
        imagefilledrectangle($image, 0, 0, $width - 1, $height - 1, $color);

        $tmp = tempnam(sys_get_temp_dir(), 'tpl_');
        imagepng($image, $tmp);
        imagedestroy($image);

        return new UploadedFile($tmp, $name, 'image/png', null, true);
    }

    private function countTextBandsBelowQr(string $path): int
    {
        $image = imagecreatefromstring(Storage::disk('public')->get($path));
        $width = imagesx($image);
        $height = imagesy($image);
        $short = min($width, $height);
        $qrSize = (int) round(min(max($short * 0.165, 92), $short * 0.30));
        $pad = (int) max(7, round($qrSize * 0.075));
        $topPad = (int) max(7, round($pad * 0.9));
        $dividerGap = (int) max(4, round($pad * 0.55));
        $cornerRadius = (int) max(12, round($qrSize * 0.14));
        $panelWidth = $qrSize + 2 * $pad;
        $boxX = $width - $panelWidth;
        $startY = $topPad + $qrSize + $dividerGap + 3;

        $inBand = false;
        $bands = 0;

        for ($y = $startY; $y < min($height, $startY + 120) && (imagecolorat($image, $width - 5, $y) & 0xFF) > 220; $y++) {
            $dark = 0;
            for ($x = $boxX + $cornerRadius + 2; $x < $width - $pad; $x++) {
                $rgb = imagecolorat($image, $x, $y);
                $r = ($rgb >> 16) & 0xFF;
                $g = ($rgb >> 8) & 0xFF;
                $b = $rgb & 0xFF;
                if ($r < 200 || $g < 170 || $b < 170) {
                    $dark++;
                }
            }

            if ($dark > 4) {
                if (! $inBand) {
                    $bands++;
                    $inBand = true;
                }
            } else {
                $inBand = false;
            }
        }

        imagedestroy($image);

        return $bands;
    }
}
