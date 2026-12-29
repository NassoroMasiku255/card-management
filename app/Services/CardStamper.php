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
        imagealphablending($canvas, true);
        $white = imagecolorallocate($canvas, 255, 255, 255);
        imagefill($canvas, 0, 0, $white);
        imagecopy($canvas, $card, 0, 0, 0, 0, $width, $height);

        $short = min($width, $height);
        $qrSize = (int) round(min(max($short * 0.165, 92), $short * 0.30));
        $pad = (int) max(7, round($qrSize * 0.075));
        $topPad = (int) max(7, round($pad * 0.9));
        $bottomPad = (int) max(8, round($pad * 1.0));
        $cornerRadius = (int) max(12, round($qrSize * 0.14));

        $label = strtoupper($type);
        $font = resource_path('fonts/DejaVuSans-Bold.ttf');
        $useTtf = function_exists('imagettftext') && is_file($font);

        $panelWidth = $qrSize + 2 * $pad;
        $innerWidth = $qrSize;

        // Card type pill + Guest ID share a single compact horizontal row.
        $pillFontSize = max(6.5, $qrSize * 0.076);
        $idFontSize = max(6.0, $qrSize * 0.068);
        $inlineGap = $guestId !== '' ? (int) max(4, round($qrSize * 0.045)) : 0;
        $pillPadX = (int) max(5, round($qrSize * 0.055));
        $pillPadY = (int) max(2, round($qrSize * 0.028));

        [$textWidth, $textHeight] = $this->textSize($label, $pillFontSize, $font, $useTtf, 2);
        $pillWidth = $textWidth + 2 * $pillPadX;
        [$idWidth, $idHeight] = $guestId !== '' ? $this->textSize($guestId, $idFontSize, $font, $useTtf, 1) : [0, 0];

        // Scale down slightly if pill + Guest ID exceeds the QR width so they always stay on one crisp line.
        while ($guestId !== '' && ($pillWidth + $inlineGap + $idWidth) > $innerWidth && $idFontSize > 5.0) {
            $idFontSize = max(5.0, $idFontSize - 0.5);
            $pillFontSize = max(5.5, $pillFontSize - 0.4);
            $pillPadX = max(4, $pillPadX - 1);
            [$textWidth, $textHeight] = $this->textSize($label, $pillFontSize, $font, $useTtf, 1);
            $pillWidth = $textWidth + 2 * $pillPadX;
            [$idWidth, $idHeight] = $this->textSize($guestId, $idFontSize, $font, $useTtf, 1);
        }

        // On small cards the fonts hit their legibility floor first, so grow the panel to fit the row.
        $metaRowWidth = $pillWidth + ($guestId !== '' ? $inlineGap + $idWidth : 0);
        $innerWidth = max($innerWidth, $metaRowWidth);
        $panelWidth = $innerWidth + 2 * $pad;
        $qrInset = intdiv($panelWidth - $qrSize, 2);

        $pillHeight = $textHeight + 2 * $pillPadY;
        $metaRowHeight = max($pillHeight, $idHeight);

        $dividerGap = (int) max(4, round($pad * 0.55));
        $metaGap = (int) max(5, round($pad * 0.6));

        $nameLines = [];
        $nameFontSize = max(6.5, $qrSize * 0.074);
        $nameLineHeight = 0;
        $nameGap = 0;
        $nameLineSpacing = (int) max(2, round($pad * 0.3));

        if ($guestName !== '') {
            $nameLines = $this->wrapText($guestName, $innerWidth, $nameFontSize, $font, $useTtf, 2, 2);
            [, $nameLineHeight] = $this->textSize('Ag', $nameFontSize, $font, $useTtf, 2);
            $nameGap = (int) max(4, round($pad * 0.55));
        }

        $nameBlockHeight = $nameLines !== []
            ? $nameGap + (count($nameLines) * $nameLineHeight) + ((count($nameLines) - 1) * $nameLineSpacing)
            : 0;

        $panelHeight = $topPad + $qrSize + $dividerGap + 1 + $metaGap + $metaRowHeight + $nameBlockHeight + $bottomPad;

        // Docked flush at the exact top-right corner of the card.
        $x = $width - $panelWidth;
        $y = 0;

        // Silky-smooth distance-field drop shadow around the left edge, bottom-left curve, and bottom edge.
        $shadowSpread = (int) max(6, round($short * 0.012));
        $this->drawCornerDockShadow($canvas, $x, $y, $width - 1, $panelHeight - 1, $cornerRadius, $shadowSpread);

        // Crisp pure white corner dock panel with rounded bottom-left corner.
        $this->fillCornerDockPanel($canvas, $x, $y, $width - 1, $panelHeight - 1, $cornerRadius, $white);

        // Subtle champagne-gold accent hairline framing the inner left & bottom edges.
        $accentBorder = imagecolorallocate($canvas, 212, 175, 55);
        $this->strokeCornerDockBorder($canvas, $x, $y, $width - 1, $panelHeight - 1, $cornerRadius, $accentBorder);

        // High-contrast QR code (resampling keeps modules crisp).
        $qr = (new QRCode(new QROptions([
            'outputType' => QROutputInterface::GDIMAGE_PNG,
            'returnResource' => true,
            'eccLevel' => EccLevel::H,
            'scale' => 10,
            'quietzoneSize' => 1,
        ])))->render($code);

        imagecopyresampled($canvas, $qr, $x + $qrInset, $y + $topPad, 0, 0, $qrSize, $qrSize, imagesx($qr), imagesy($qr));

        // Hairline divider beneath QR code.
        $dividerY = $y + $topPad + $qrSize + $dividerGap;
        $dividerColor = imagecolorallocate($canvas, 226, 232, 240);
        imageline($canvas, $x + $pad, $dividerY, $x + $panelWidth - $pad - 1, $dividerY, $dividerColor);

        // Single-line row: [SINGLE/DOUBLE pill]  Guest ID
        $metaTop = $dividerY + 1 + $metaGap;
        $rowStartX = (int) round($x + ($panelWidth - $metaRowWidth) / 2);

        $pillX = $rowStartX;
        $pillY = (int) round($metaTop + ($metaRowHeight - $pillHeight) / 2);
        $pillBg = $type === 'double'
            ? imagecolorallocate($canvas, 190, 18, 60)   // Nialike crimson
            : imagecolorallocate($canvas, 30, 41, 59);   // Deep charcoal slate

        $this->fillRoundedPill($canvas, $pillX, $pillY, $pillX + $pillWidth - 1, $pillY + $pillHeight - 1, $pillBg);

        $textX = (int) round($pillX + ($pillWidth - $textWidth) / 2);
        $textTop = (int) round($pillY + ($pillHeight - $textHeight) / 2);

        $useTtf
            ? imagettftext($canvas, $pillFontSize, 0, $textX, $textTop + $textHeight, $white, $font, $label)
            : imagestring($canvas, 2, $textX, $textTop, $label, $white);

        if ($guestId !== '') {
            $idX = $pillX + $pillWidth + $inlineGap;
            $idTop = (int) round($metaTop + ($metaRowHeight - $idHeight) / 2);
            $slate = imagecolorallocate($canvas, 71, 85, 105);

            $useTtf
                ? imagettftext($canvas, $idFontSize, 0, $idX, $idTop + $idHeight, $slate, $font, $guestId)
                : imagestring($canvas, 1, $idX, $idTop, $guestId, $slate);
        }

        $cursorTop = $metaTop + $metaRowHeight;
        $dark = imagecolorallocate($canvas, 17, 24, 39);

        if ($nameLines !== []) {
            $lineTop = $cursorTop + $nameGap;

            foreach ($nameLines as $line) {
                [$lineWidth] = $this->textSize($line, $nameFontSize, $font, $useTtf, 2);
                $lineX = (int) round($x + ($panelWidth - $lineWidth) / 2);

                $useTtf
                    ? imagettftext($canvas, $nameFontSize, 0, $lineX, $lineTop + $nameLineHeight, $dark, $font, $line)
                    : imagestring($canvas, 2, $lineX, $lineTop, $line, $dark);

                $lineTop += $nameLineHeight + $nameLineSpacing;
            }
        }

        ob_start();
        imagejpeg($canvas, null, 93);

        return (string) ob_get_clean();
    }

    /**
     * Draw a filled rectangle docked flush to the top-right corner with only the
     * bottom-left corner smoothly rounded.
     */
    private function fillCornerDockPanel(GdImage $canvas, int $x1, int $y1, int $x2, int $y2, int $radius, int $color): void
    {
        $r = max(0, min($radius, (int) floor(($x2 - $x1) / 2), (int) floor(($y2 - $y1) / 2)));

        if ($r === 0) {
            imagefilledrectangle($canvas, $x1, $y1, $x2, $y2, $color);

            return;
        }

        // Main upper rectangle (full width, down to start of bottom-left curve).
        imagefilledrectangle($canvas, $x1, $y1, $x2, $y2 - $r, $color);
        // Bottom-right strip beside the rounded corner.
        imagefilledrectangle($canvas, $x1 + $r, $y2 - $r + 1, $x2, $y2, $color);
        // Smooth bottom-left quarter-circle.
        imagefilledellipse($canvas, $x1 + $r, $y2 - $r, $r * 2, $r * 2, $color);
    }

    /**
     * Draw a smooth distance-field drop shadow outside the left edge, bottom-left
     * rounded corner, and bottom edge of the top-right corner dock panel.
     */
    private function drawCornerDockShadow(GdImage $canvas, int $x1, int $y1, int $x2, int $y2, int $radius, int $spread): void
    {
        $r = max(1, min($radius, (int) floor(($x2 - $x1) / 2), (int) floor(($y2 - $y1) / 2)));
        $cx = $x1 + $r;
        $cy = $y2 - $r;
        $minX = max(0, $x1 - $spread);
        $maxY = min(imagesy($canvas) - 1, $y2 + $spread);

        for ($py = $y1; $py <= $maxY; $py++) {
            $rowEnd = $py <= $y2 ? $x1 - 1 : $x2;

            // Near the bottom-left curve we also include pixels inside the (x1..cx, cy..y2) corner box
            if ($py > $cy && $py <= $y2) {
                $rowEnd = $cx;
            }

            for ($px = $minX; $px <= $rowEnd; $px++) {
                if ($px < $cx && $py > $cy) {
                    $dist = hypot($cx - $px, $py - $cy) - $r;
                } elseif ($px < $x1 && $py <= $cy) {
                    $dist = (float) ($x1 - $px);
                } elseif ($py > $y2 && $px >= $cx) {
                    $dist = (float) ($py - $y2);
                } else {
                    continue;
                }

                if ($dist <= 0.0 || $dist > $spread) {
                    continue;
                }

                $t = $dist / ($spread + 1.0);
                // Smooth quadratic falloff: max ~22% opacity right at edge, fading cleanly to 0%
                $opacity = 0.22 * (1.0 - $t) * (1.0 - $t);
                $alpha = (int) round(127 * (1.0 - $opacity));
                $color = imagecolorallocatealpha($canvas, 15, 23, 42, min(126, max(0, $alpha)));
                imagesetpixel($canvas, $px, $py, $color);
            }
        }
    }

    /**
     * Stroke a crisp 2px accent hairline along the left edge, bottom-left curve,
     * and bottom edge of the top-right corner dock panel.
     */
    private function strokeCornerDockBorder(GdImage $canvas, int $x1, int $y1, int $x2, int $y2, int $radius, int $color): void
    {
        $r = max(0, min($radius, (int) floor(($x2 - $x1) / 2), (int) floor(($y2 - $y1) / 2)));

        for ($t = 0; $t < 2; $t++) {
            $lx = $x1 + $t;
            $by = $y2 - $t;
            $cr = max(1, $r - $t);

            imageline($canvas, $lx, $y1, $lx, $y2 - $r, $color);
            imageline($canvas, $x1 + $r, $by, $x2, $by, $color);
            imagearc($canvas, $x1 + $r, $y2 - $r, $cr * 2, $cr * 2, 90, 180, $color);
        }
    }

    /**
     * Draw a fully rounded horizontal pill badge.
     */
    private function fillRoundedPill(GdImage $canvas, int $x1, int $y1, int $x2, int $y2, int $color): void
    {
        $h = $y2 - $y1;
        $r = (int) floor($h / 2);

        if ($r <= 1 || ($x2 - $x1) <= $h) {
            imagefilledrectangle($canvas, $x1, $y1, $x2, $y2, $color);

            return;
        }

        imagefilledrectangle($canvas, $x1 + $r, $y1, $x2 - $r, $y2, $color);
        imagefilledellipse($canvas, $x1 + $r, $y1 + $r, $r * 2, $h, $color);
        imagefilledellipse($canvas, $x2 - $r, $y1 + $r, $r * 2, $h, $color);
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
