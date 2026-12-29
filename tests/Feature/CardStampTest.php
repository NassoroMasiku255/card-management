<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\Guest;
use App\Models\Invitation;
use App\Models\User;
use chillerlan\QRCode\QRCode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CardStampTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
    }

    public function test_uploaded_card_gets_the_guest_qr_code_and_card_type_on_the_top_right(): void
    {
        [$user, $event, $guest, $invitation] = $this->makeInvitation(80000);

        $this->actingAs($user)->post(
            route('events.invitations.upload-card', [$event, $invitation]),
            ['card_image' => UploadedFile::fake()->image('card.png', 600, 900)],
            ['Accept' => 'application/json']
        )->assertOk();

        $invitation->refresh();
        $disk = Storage::disk('public');

        $this->assertNotNull($invitation->card_original_path);
        $this->assertNotSame($invitation->card_original_path, $invitation->card_image_path);
        $this->assertSame('single', $invitation->card_stamped_type);
        $disk->assertExists([$invitation->card_original_path, $invitation->card_image_path]);
        $this->assertSame(asset('storage/'.$invitation->card_image_path), $invitation->card_image_url);

        $stamped = imagecreatefromstring($disk->get($invitation->card_image_path));
        $this->assertSame([600, 900], [imagesx($stamped), imagesy($stamped)]);
        $this->assertSame($guest->unique_id, (string) (new QRCode)->readFromBlob($disk->get($invitation->card_image_path)));

        // Exact top-right corner (599, 0) is docked flush with the white badge.
        $exactCorner = imagecolorsforindex($stamped, imagecolorat($stamped, 599, 0));
        $bottomLeft = imagecolorsforindex($stamped, imagecolorat($stamped, 20, 880));
        $this->assertGreaterThan(240, $exactCorner['red'] + 0);
        $this->assertLessThan(20, $bottomLeft['red']);
    }

    public function test_widest_guest_ids_stay_inside_the_badge_and_the_qr_still_scans(): void
    {
        $method = new \ReflectionMethod(\App\Services\CardStamper::class, 'render');

        foreach ([400, 600, 1080] as $width) {
            foreach (['G1-IIIIIIII', 'G1-WWMWQMWW', 'G1250-WWWWWWWW'] as $guestId) {
                $card = imagecreatetruecolor($width, (int) ($width * 1.5));
                $jpeg = $method->invoke(app(\App\Services\CardStamper::class), $card, $guestId, 'double', $guestId);
                $stamped = imagecreatefromstring($jpeg);

                // Decode only the badge corner: reading the full card exhausts PHP's memory limit.
                $side = (int) ($width * 0.4);
                $corner = imagecrop($stamped, ['x' => $width - $side, 'y' => 0, 'width' => $side, 'height' => $side]);
                ob_start();
                imagepng($corner);
                $this->assertSame($guestId, (string) (new QRCode)->readFromBlob((string) ob_get_clean()), "{$guestId} at {$width}px");

                for ($y = 2; $y < 100; $y++) {
                    $rgb = imagecolorat($stamped, $width - 3, $y);
                    $this->assertGreaterThan(200, ($rgb >> 8) & 0xFF, "{$guestId} reaches the card edge at {$width}px");
                }
            }
        }
    }

    public function test_stamp_adds_the_guest_id_under_the_card_type(): void
    {
        [$user, $event, , $invitation] = $this->makeInvitation(150000);

        $this->actingAs($user)->post(
            route('events.invitations.upload-card', [$event, $invitation]),
            ['card_image' => UploadedFile::fake()->image('card.png', 600, 900)],
            ['Accept' => 'application/json']
        )->assertOk();

        $stamped = imagecreatefromstring(Storage::disk('public')->get($invitation->refresh()->card_image_path));

        // Below the QR code and hairline divider, the flush corner badge has a single
        // metadata row containing both the DOUBLE pill (crimson) and the Guest ID (slate).
        $hasCrimsonPill = false;
        $hasSlateGuestId = false;

        for ($y = 112; (imagecolorat($stamped, 595, $y) & 0xFF) > 220; $y++) {
            for ($x = 490; $x < 592; $x++) {
                $rgb = imagecolorat($stamped, $x, $y);
                $r = ($rgb >> 16) & 0xFF;
                $g = ($rgb >> 8) & 0xFF;
                $b = $rgb & 0xFF;

                // Crimson pill pixel (high red, low green)
                if ($r > 150 && $g < 60 && $b < 90) {
                    $hasCrimsonPill = true;
                }

                // Slate guest ID text pixel (balanced muted dark blue-gray)
                if ($r < 120 && $g < 130 && $b < 150 && abs($r - $g) < 30) {
                    $hasSlateGuestId = true;
                }
            }
        }

        $this->assertTrue($hasCrimsonPill, 'Expected DOUBLE pill badge below QR code.');
        $this->assertTrue($hasSlateGuestId, 'Expected Guest ID beside the DOUBLE pill badge.');

        // Nothing is added at the bottom-right.
        $this->assertLessThan(20, imagecolorat($stamped, 600 - 40, 900 - 40) >> 16);
    }

    public function test_already_stamped_cards_can_be_stamped_again(): void
    {
        [$user, $event, , $invitation] = $this->makeInvitation(80000);

        $this->actingAs($user)->post(
            route('events.invitations.upload-card', [$event, $invitation]),
            ['card_image' => UploadedFile::fake()->image('card.jpg', 600, 900)],
            ['Accept' => 'application/json']
        )->assertOk();
        $oldStamp = $invitation->refresh()->card_image_path;

        $this->artisan('cards:stamp')->expectsOutput('Stamped 0 card(s), failed 0.')->assertSuccessful();
        $this->artisan('cards:stamp --all')->expectsOutput('Stamped 1 card(s), failed 0.')->assertSuccessful();
        $this->assertNotSame($oldStamp, $invitation->refresh()->card_image_path);
        Storage::disk('public')->assertMissing($oldStamp);
        Storage::disk('public')->assertExists($invitation->card_original_path);
    }

    public function test_card_is_restamped_when_payment_changes_the_card_type(): void
    {
        [$user, $event, $guest, $invitation] = $this->makeInvitation(80000);

        $this->actingAs($user)->post(
            route('events.invitations.upload-card', [$event, $invitation]),
            ['card_image' => UploadedFile::fake()->image('card.jpg', 600, 900)],
            ['Accept' => 'application/json']
        )->assertOk();

        $singleCard = $invitation->refresh()->card_image_path;

        $guest->update(['paid_amount' => 150000]);
        $invitation->refresh();

        $this->assertSame('double', $invitation->card_stamped_type);
        $this->assertNotSame($singleCard, $invitation->card_image_path);
        Storage::disk('public')->assertMissing($singleCard);
        Storage::disk('public')->assertExists([$invitation->card_original_path, $invitation->card_image_path]);

        $guest->update(['paid_amount' => 160000]);
        $this->assertSame($invitation->card_image_path, $invitation->fresh()->card_image_path);
    }

    public function test_replacing_a_card_removes_the_old_upload_and_stamp(): void
    {
        [$user, $event, , $invitation] = $this->makeInvitation(80000);

        foreach (['first.jpg', 'second.jpg'] as $file) {
            $this->actingAs($user)->post(
                route('events.invitations.upload-card', [$event, $invitation]),
                ['card_image' => UploadedFile::fake()->image($file, 600, 900)],
                ['Accept' => 'application/json']
            )->assertOk();

            $paths[] = [$invitation->refresh()->card_original_path, $invitation->card_image_path];
        }

        Storage::disk('public')->assertMissing($paths[0]);
        Storage::disk('public')->assertExists($paths[1]);
    }

    public function test_command_stamps_cards_uploaded_before_stamping(): void
    {
        [, $event, $guest, $invitation] = $this->makeInvitation(150000);
        $legacy = "invitation-cards/{$event->id}/legacy.jpg";
        Storage::disk('public')->put($legacy, UploadedFile::fake()->image('legacy.jpg', 500, 700)->getContent());
        $invitation->update(['card_image_path' => $legacy]);

        $this->artisan('cards:stamp')->expectsOutput('Stamped 1 card(s), failed 0.')->assertSuccessful();

        $invitation->refresh();
        $this->assertSame($legacy, $invitation->card_original_path);
        $this->assertSame('double', $invitation->card_stamped_type);
        $this->assertSame($guest->unique_id, (string) (new QRCode)->readFromBlob(Storage::disk('public')->get($invitation->card_image_path)));

        $this->artisan('cards:stamp')->expectsOutput('Stamped 0 card(s), failed 0.')->assertSuccessful();
    }

    private function makeInvitation(float $paid): array
    {
        $user = User::create([
            'name' => 'Host',
            'email' => 'host-'.uniqid().'@example.com',
            'password' => bcrypt('password123'),
        ]);

        $event = Event::create([
            'user_id' => $user->id,
            'name' => 'Wedding',
            'slug' => 'wedding-'.uniqid(),
            'event_date' => now()->addMonth()->toDateString(),
            'location' => 'Dar es Salaam',
        ]);

        $guest = Guest::create([
            'event_id' => $event->id,
            'full_name' => 'Jane Doe',
            'phone_number' => '0712345678',
            'paid_amount' => $paid,
        ]);

        $invitation = Invitation::create([
            'event_id' => $event->id,
            'guest_id' => $guest->id,
            'qr_code_data' => $guest->unique_id,
        ]);

        return [$user, $event, $guest, $invitation];
    }
}
