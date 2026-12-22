<?php

namespace App\Console\Commands;

use App\Models\Event;
use App\Models\Invitation;
use App\Services\CardStamper;
use Illuminate\Console\Command;

class StampCards extends Command
{
    protected $signature = 'cards:stamp {--event= : Only this event ID}
        {--all : Also stamp again cards that are already stamped}';

    protected $description = 'Stamp QR code, card type, guest ID (and optional guest name) on invitation cards and event templates';

    public function handle(CardStamper $stamper): int
    {
        $stamped = $failed = 0;

        if ($this->option('all')) {
            Invitation::whereNotNull('card_original_path')
                ->when($this->option('event'), fn ($query, $event) => $query->where('event_id', $event))
                ->with(['guest', 'event'])
                ->each(function (Invitation $invitation) use ($stamper, &$stamped, &$failed) {
                    $stamper->stamp($invitation) ? $stamped++ : $failed++;
                });
        }

        Invitation::whereNotNull('card_image_path')
            ->whereNull('card_original_path')
            ->whereNull('card_stamped_source')
            ->when($this->option('event'), fn ($query, $event) => $query->where('event_id', $event))
            ->with(['guest', 'event'])
            ->each(function (Invitation $invitation) use ($stamper, &$stamped, &$failed) {
                $invitation->forceFill(['card_original_path' => $invitation->card_image_path])->saveQuietly();

                if ($stamper->stamp($invitation)) {
                    $stamped++;
                } else {
                    $invitation->forceFill(['card_original_path' => null])->saveQuietly();
                    $failed++;
                }
            });

        Event::query()
            ->where(function ($query) {
                $query->whereNotNull('card_template_path')
                    ->orWhereNotNull('single_card_template_path')
                    ->orWhereNotNull('double_card_template_path');
            })
            ->when($this->option('event'), fn ($query, $event) => $query->where('id', $event))
            ->each(function (Event $event) use ($stamper, &$stamped, &$failed) {
                $result = $stamper->propagateEventTemplates($event, (bool) $this->option('all'), (bool) $this->option('all'));
                $stamped += $result['stamped'];
                $failed += $result['failed'];
            });

        $this->info("Stamped {$stamped} card(s), failed {$failed}.");

        return self::SUCCESS;
    }
}
