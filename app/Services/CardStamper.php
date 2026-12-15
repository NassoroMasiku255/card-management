<?php

namespace App\Services;

use App\Models\Invitation;
use App\Support\Uploads;
use chillerlan\QRCode\Common\EccLevel;
use chillerlan\QRCode\Output\QROutputInterface;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;
use GdImage;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Puts the guest's QR code, card type (SINGLE / DOUBLE) and guest ID on the
 * top-right of an uploaded invitation card. The upload is kept in card_original_path;
 * the stamped copy becomes card_image_path.
 */
class CardStamper
{
    public function cardType(Invitation $invitation): string
    {
        return $invitation->cardType();
    }

    public function stamp(Invitation $invitation): bool
    {
        $original = $invitation->card_original_path;

        if (! $original || ! function_exists('imagecreatefromstring')) {
            return false;
        }

        $type = $this->cardType($invitation);

        try {
            $card = @imagecreatefromstring((string) Uploads::disk()->get($original));

            if (! $card) {
                throw new RuntimeException('The card image could not be read.');
            }

            $invitation->loadMissing('guest');
            $guestId = (string) ($invitation->guest?->unique_id ?: $invitation->qr_code_data);
            $jpeg = $this->render($card, (string) $invitation->qr_code_data, $type, $guestId);
            $path = 'invitation-cards/'.$invitation->event_id.'/stamped/'.$invitation->id.'-'.$type.'-'.Str::lower(Str::random(8)).'.jpg';
            Uploads::disk()->put($path, $jpeg);
        } catch (Throwable $e) {
            Log::warning('Could not add the QR code to the invitation card.', [
                'invitation_id' => $invitation->id,
                'error' => $e->getMessage(),
            ]);

            return false;
        }

        $previous = $invitation->card_image_path;
        $invitation->forceFill(['card_image_path' => $path, 'card_stamped_type' => $type])->saveQuietly();

        if ($previous && $previous !== $original && $previous !== $path) {
            Uploads::delete($previous);
        }

        return true;
    }

    public function restampIfTypeChanged(Invitation $invitation): void
    {
        if ($invitation->card_original_path && $this->cardType($invitation) !== $invitation->card_stamped_type) {
            $this->stamp($invitation);
        }
    }

    private function render(GdImage $card, string $code, string $type, string $guestId): string
    {
        $width = imagesx($card);
        $height = imagesy($card);

        $canvas = imagecreatetruecolor($width, $height);
        $white = imagecolorallocate($canvas, 255, 255, 255);
        imagefill($canvas, 0, 0, $white);
        imagecopy($canvas, $card, 0, 0, 0, 0, $width, $height);

        $short = min($width, $height);
        $qrSize = (int) round(min(max($short * 0.22, 110), $short * 0.4));
        $pad = (int) max(6, round($qrSize * 0.06));
        $margin = (int) max(8, round($short * 0.03));
        $label = strtoupper($type);
        $font = resource_path('fonts/DejaVuSans-Bold.ttf');
        $useTtf = function_exists('imagettftext') && is_file($font);
        $fontSize = max(9, $qrSize * 0.1);

        [$textWidth, $textHeight] = $this->textSize($label, $fontSize, $font, $useTtf, 5);

        $idFontSize = max(7, $qrSize * 0.065);
        [$idWidth, $idHeight] = $guestId !== '' ? $this->textSize($guestId, $idFontSize, $font, $useTtf, 2) : [0, 0];
        $idGap = $guestId !== '' ? (int) max(3, round($pad * 0.6)) : 0;

        $panelWidth = $qrSize + 2 * $pad;
        $panelHeight = $qrSize + 3 * $pad + $textHeight + $idGap + $idHeight;
        $x = $width - $margin - $panelWidth;
        $y = $margin;

        imagefilledrectangle($canvas, $x, $y, $x + $panelWidth - 1, $y + $panelHeight - 1, $white);

        $qr = (new QRCode(new QROptions([
            'outputType' => QROutputInterface::GDIMAGE_PNG,
            'returnResource' => true,
            'eccLevel' => EccLevel::H,
            'scale' => 10,
            'quietzoneSize' => 1,
        ])))->render($code);

        imagecopyresized($canvas, $qr, $x + $pad, $y + $pad, 0, 0, $qrSize, $qrSize, imagesx($qr), imagesy($qr));

        $color = $type === 'double'
            ? imagecolorallocate($canvas, 185, 28, 28)
            : imagecolorallocate($canvas, 17, 24, 39);
        $textX = (int) round($x + ($panelWidth - $textWidth) / 2);
        $textTop = $y + $qrSize + 2 * $pad;

        $useTtf
            ? imagettftext($canvas, $fontSize, 0, $textX, $textTop + $textHeight, $color, $font, $label)
            : imagestring($canvas, 5, $textX, $textTop, $label, $color);

        if ($guestId !== '') {
            $idX = (int) round($x + ($panelWidth - $idWidth) / 2);
            $idTop = $textTop + $textHeight + $idGap;
            $gray = imagecolorallocate($canvas, 75, 85, 99);

            $useTtf
                ? imagettftext($canvas, $idFontSize, 0, $idX, $idTop + $idHeight, $gray, $font, $guestId)
                : imagestring($canvas, 2, $idX, $idTop, $guestId, $gray);
        }

        ob_start();
        imagejpeg($canvas, null, 90);

        return (string) ob_get_clean();
    }

    /** @return array{0: int, 1: int} */
    private function textSize(string $text, float $size, string $font, bool $useTtf, int $builtinFont): array
    {
        if ($useTtf) {
            $box = imagettfbbox($size, 0, $font, $text);

            return [abs($box[2] - $box[0]), abs($box[7] - $box[1])];
        }

        return [imagefontwidth($builtinFont) * strlen($text), imagefontheight($builtinFont)];
    }
}
