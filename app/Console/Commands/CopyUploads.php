<?php

namespace App\Console\Commands;

use App\Models\Event;
use App\Models\Invitation;
use App\Support\Uploads;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

class CopyUploads extends Command
{
    protected $signature = 'uploads:copy {--from=public : Disk the files are on now}';

    protected $description = 'Copy event covers and invitation cards to the UPLOADS_DISK disk, skipping files already there';

    public function handle(): int
    {
        $from = (string) $this->option('from');
        $to = Uploads::diskName();

        if ($from === $to) {
            $this->error("UPLOADS_DISK is already [{$to}]. Set UPLOADS_DISK to the new disk first.");

            return self::FAILURE;
        }

        $source = Storage::disk($from);
        $target = Uploads::disk();

        $paths = Event::whereNotNull('cover_image')->pluck('cover_image')
            ->merge(Event::whereNotNull('card_template_path')->pluck('card_template_path'))
            ->merge(Event::whereNotNull('single_card_template_path')->pluck('single_card_template_path'))
            ->merge(Event::whereNotNull('double_card_template_path')->pluck('double_card_template_path'))
            ->merge(Invitation::whereNotNull('card_image_path')->pluck('card_image_path'))
            ->merge(Invitation::whereNotNull('card_original_path')->pluck('card_original_path'))
            ->filter()
            ->unique();

        $copied = $skipped = $missing = 0;

        foreach ($paths as $path) {
            if ($target->exists($path)) {
                $skipped++;

                continue;
            }

            if (! $source->exists($path)) {
                $missing++;
                $this->warn("Missing on [{$from}]: {$path}");

                continue;
            }

            $target->writeStream($path, $source->readStream($path));
            $copied++;
        }

        $this->info("Copied {$copied}, already on [{$to}] {$skipped}, missing on [{$from}] {$missing}.");

        return self::SUCCESS;
    }
}
