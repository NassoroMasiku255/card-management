<?php

namespace App\Services;

use App\Models\Event;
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
 * Stamps the guest's QR code, card type (SINGLE / DOUBLE), guest ID, and
 * optionally guest name on the top-right of a card template or custom upload.
 *
 * Custom per-guest uploads live in card_original_path; otherwise the event's
 * single/double card template is used. The guest-specific stamped copy becomes
 * card_image_path.
 */
class CardStamper
{
    public function cardType(Invitation $invitation): string
    {
        return $invitation->cardType();
    }

    /**
     * Resolve the base image path to stamp for this invitation:
     * custom per-guest upload first, then the event's matching Single/Double template.
     */
    public function sourcePath(Invitation $invitation): ?string
    {
        if ($invitation->card_original_path) {
            return $invitation->card_original_path;
        }

        $invitation->loadMissing('event');

        return $invitation->event?->cardTemplatePathFor($this->cardType($invitation));
    }

    public function needsStamping(Invitation $invitation): bool
    {
        $source = $this->sourcePath($invitation);

        if (! $source) {
            return false;
        }

        $type = $this->cardType($invitation);
        $withName = $invitation->shouldStampGuestName();

        return ! $invitation->card_image_path
            || $invitation->card_stamped_type !== $type
            || (bool) $invitation->card_stamped_with_name !== $withName
            || ($invitation->card_stamped_source !== null && $invitation->card_stamped_source !== $source)
            || ($invitation->card_stamped_source === null && $invitation->card_original_path === null);
    }

    public function stamp(Invitation $invitation): bool
    {
        $source = $this->sourcePath($invitation);

        if (! $source || ! function_exists('imagecreatefromstring')) {
            return false;
        }

        $type = $this->cardType($invitation);
        $withName = $invitation->shouldStampGuestName();

        try {
            $raw = Uploads::disk()->get($source);

            if (! is_string($raw) || $raw === '') {
                throw new RuntimeException("The card template or image [{$source}] could not be found.");
            }

            $card = @imagecreatefromstring($raw);

            if (! $card) {
                throw new RuntimeException('The card image could not be read.');
            }

            $invitation->loadMissing(['guest', 'event']);
            $guestId = (string) ($invitation->guest?->unique_id ?: $invitation->qr_code_data);
            $guestName = $withName ? trim((string) ($invitation->guest?->full_name ?? '')) : '';
            $jpeg = $this->render($card, (string) $invitation->qr_code_data, $type, $guestId, $guestName);
            $path = 'invitation-cards/'.$invitation->event_id.'/stamped/'.$invitation->id.'-'.$type.'-'.Str::lower(Str::random(8)).'.jpg';
            Uploads::disk()->put($path, $jpeg);
        } catch (Throwable $e) {
            Log::warning('Could not add the QR code to the invitation card.', [
                'invitation_id' => $invitation->id,
                'source' => $source,
                'error' => $e->getMessage(),
            ]);

            return false;
        }

        $previous = $invitation->card_image_path;
        $invitation->forceFill([
            'card_image_path' => $path,
            'card_stamped_type' => $type,
            'card_stamped_with_name' => $withName,
            'card_stamped_source' => $source,
        ])->saveQuietly();

        $protected = array_filter([
            $path,
            $source,
            $invitation->card_original_path,
            $invitation->event?->card_template_path,
            $invitation->event?->single_card_template_path,
            $invitation->event?->double_card_template_path,
        ]);

        if ($previous && ! in_array($previous, $protected, true)) {
            Uploads::delete($previous);
        }

        return true;
    }

    public function syncForInvitation(Invitation $invitation): bool
    {
        if (! $this->needsStamping($invitation)) {
            return false;
        }

        return $this->stamp($invitation);
    }

    public function restampIfTypeChanged(Invitation $invitation): void
    {
        $this->syncForInvitation($invitation);
    }

    /**
     * Propagate event Single/Double card templates (and guest-name stamping option)
     * to every guest of the event who qualifies for an invitation.
     *
     * @return array{stamped: int, skipped: int, failed: int, eligible: int}
     */
    public function propagateEventTemplates(Event $event, bool $force = false, bool $onlyTemplateBacked = false): array
    {
        $stamped = 0;
        $skipped = 0;
        $failed = 0;

        $guestsQuery = $event->guests()->with('invitation');
        $event->applyInvitationEligibilityFilter($guestsQuery);
        $guests = $guestsQuery->get();

        foreach ($guests as $guest) {
            $invitation = $guest->invitation;
            $justCreated = false;

            if (! $invitation) {
                $invitation = Invitation::create([
                    'event_id' => $event->id,
                    'guest_id' => $guest->id,
                    'qr_code_data' => $guest->unique_id,
                ]);
                $justCreated = true;
            }

            if ($onlyTemplateBacked && $invitation->card_original_path) {
                $skipped++;

                continue;
            }

            $invitation->setRelation('event', $event)->setRelation('guest', $guest);

            if (! $this->sourcePath($invitation)) {
                $skipped++;

                continue;
            }

            // Invitation::created may have already stamped the new invitation.
            if ($justCreated && ! $this->needsStamping($invitation)) {
                $stamped++;

                continue;
            }

            if ($force || $this->needsStamping($invitation)) {
                $this->stamp($invitation) ? $stamped++ : $failed++;
            } else {
                $skipped++;
            }
        }

        return [
            'stamped' => $stamped,
            'skipped' => $skipped,
            'failed' => $failed,
            'eligible' => $guests->count(),
        ];
    }

    private function render(GdImage $card, string $code, string $type, string $guestId, string $guestName = ''): string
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

        $nameLines = [];
        $nameFontSize = max(7, $qrSize * 0.075);
        $nameLineHeight = 0;
        $nameGap = 0;
        $nameLineSpacing = (int) max(2, round($pad * 0.4));

        if ($guestName !== '') {
            $nameLines = $this->wrapText($guestName, $qrSize, $nameFontSize, $font, $useTtf, 3, 2);
            [, $nameLineHeight] = $this->textSize('Ag', $nameFontSize, $font, $useTtf, 3);
            $nameGap = (int) max(4, round($pad * 0.7));
        }

        $nameBlockHeight = $nameLines !== []
            ? $nameGap + (count($nameLines) * $nameLineHeight) + ((count($nameLines) - 1) * $nameLineSpacing)
            : 0;

        $panelWidth = $qrSize + 2 * $pad;
        $panelHeight = $qrSize + 3 * $pad + $textHeight + $idGap + $idHeight + $nameBlockHeight;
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

        $dark = imagecolorallocate($canvas, 17, 24, 39);
        $color = $type === 'double'
            ? imagecolorallocate($canvas, 185, 28, 28)
            : $dark;
        $textX = (int) round($x + ($panelWidth - $textWidth) / 2);
        $textTop = $y + $qrSize + 2 * $pad;

        $useTtf
            ? imagettftext($canvas, $fontSize, 0, $textX, $textTop + $textHeight, $color, $font, $label)
            : imagestring($canvas, 5, $textX, $textTop, $label, $color);

        $cursorTop = $textTop + $textHeight;

        if ($guestId !== '') {
            $idX = (int) round($x + ($panelWidth - $idWidth) / 2);
            $idTop = $cursorTop + $idGap;
            $gray = imagecolorallocate($canvas, 75, 85, 99);

            $useTtf
                ? imagettftext($canvas, $idFontSize, 0, $idX, $idTop + $idHeight, $gray, $font, $guestId)
                : imagestring($canvas, 2, $idX, $idTop, $guestId, $gray);

            $cursorTop = $idTop + $idHeight;
        }

        if ($nameLines !== []) {
            $lineTop = $cursorTop + $nameGap;

            foreach ($nameLines as $line) {
                [$lineWidth] = $this->textSize($line, $nameFontSize, $font, $useTtf, 3);
                $lineX = (int) round($x + ($panelWidth - $lineWidth) / 2);

                $useTtf
                    ? imagettftext($canvas, $nameFontSize, 0, $lineX, $lineTop + $nameLineHeight, $dark, $font, $line)
                    : imagestring($canvas, 3, $lineX, $lineTop, $line, $dark);

                $lineTop += $nameLineHeight + $nameLineSpacing;
            }
        }

        ob_start();
        imagejpeg($canvas, null, 90);

        return (string) ob_get_clean();
    }

    /**
     * Wrap text into at most $maxLines lines that fit within $maxWidth pixels.
     *
     * @return list<string>
     */
    private function wrapText(string $text, int $maxWidth, float $size, string $font, bool $useTtf, int $builtinFont, int $maxLines = 2): array
    {
        $clean = preg_replace('/\s+/', ' ', trim($text)) ?? '';

        if ($clean === '') {
            return [];
        }

        [$fullWidth] = $this->textSize($clean, $size, $font, $useTtf, $builtinFont);
        if ($fullWidth <= $maxWidth) {
            return [$clean];
        }

        $words = explode(' ', $clean);
        $lines = [];
        $current = '';

        foreach ($words as $index => $word) {
            $candidate = $current === '' ? $word : $current.' '.$word;
            [$candidateWidth] = $this->textSize($candidate, $size, $font, $useTtf, $builtinFont);

            if ($candidateWidth <= $maxWidth) {
                $current = $candidate;

                continue;
            }

            if ($current === '') {
                $lines[] = $this->truncateToWidth($word, $maxWidth, $size, $font, $useTtf, $builtinFont);
            } else {
                $lines[] = $current;
                $current = $word;
            }

            if (count($lines) === $maxLines - 1) {
                $remaining = trim($current.' '.implode(' ', array_slice($words, $index + 1)));
                if ($current === $word) {
                    $remaining = implode(' ', array_slice($words, $index));
                }
                $lines[] = $this->truncateToWidth($remaining, $maxWidth, $size, $font, $useTtf, $builtinFont);

                return $lines;
            }
        }

        if ($current !== '') {
            $lines[] = $this->truncateToWidth($current, $maxWidth, $size, $font, $useTtf, $builtinFont);
        }

        return array_slice($lines, 0, $maxLines);
    }

    private function truncateToWidth(string $text, int $maxWidth, float $size, string $font, bool $useTtf, int $builtinFont): string
    {
        [$w] = $this->textSize($text, $size, $font, $useTtf, $builtinFont);
        if ($w <= $maxWidth) {
            return $text;
        }

        $ellipsis = '...';
        $len = mb_strlen($text);

        while ($len > 1) {
            $len--;
            $candidate = rtrim(mb_substr($text, 0, $len)).$ellipsis;
            [$cw] = $this->textSize($candidate, $size, $font, $useTtf, $builtinFont);
            if ($cw <= $maxWidth) {
                return $candidate;
            }
        }

        return mb_substr($text, 0, 1).$ellipsis;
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
