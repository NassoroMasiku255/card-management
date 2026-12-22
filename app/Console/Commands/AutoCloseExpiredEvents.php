<?php

namespace App\Console\Commands;

use App\Models\Event;
use Illuminate\Console\Command;

class AutoCloseExpiredEvents extends Command
{
    protected $signature = 'events:auto-close';

    protected $description = 'Automatically mark events as closed when their event date passed by more than 5 days.';

    public function handle(): int
    {
        $closed = Event::autoCloseExpired();

        $this->info("Auto-closed {$closed} expired ".($closed === 1 ? 'event' : 'events').'.');

        return self::SUCCESS;
    }
}
