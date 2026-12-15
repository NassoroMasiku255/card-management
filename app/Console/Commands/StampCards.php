<?php

namespace App\Console\Commands;

use App\Models\Invitation;
use App\Services\CardStamper;
use Illuminate\Console\Command;

class StampCards extends Command
{
    protected $signature = 'cards:stamp {--event= : Only this event ID}
        {--all : Also stamp again cards that are already stamped}';

    protected $description = 'Add the guest QR code and card type to invitation cards uploaded before stamping existed';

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

        $this->info("Stamped {$stamped} card(s), failed {$failed}.");

        return self::SUCCESS;
    }
}
