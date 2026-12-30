<?php

namespace App\Console\Commands;

use App\Models\SmsMessage;
use App\Services\SwalaSmsService;
use Illuminate\Console\Command;

class SyncSmsStatuses extends Command
{
    protected $signature = 'sms:sync-statuses
        {--days=3 : Only check SMS sent in the last number of days}
        {--limit=50 : Most messages to check in one run}';

    protected $description = 'Ask SwalaSMS about SMS still marked as sent, in case their delivery webhook was missed';

    public function handle(SwalaSmsService $sms): int
    {
        $messages = SmsMessage::where('status', SmsMessage::STATUS_SENT)
            ->whereNotNull('provider_message_id')
            ->whereBetween('sent_at', [now()->subDays((int) $this->option('days')), now()->subMinutes(15)])
            ->inRandomOrder()
            ->limit((int) $this->option('limit'))
            ->get();

        $updated = 0;

        foreach ($messages as $message) {
            $result = $sms->refreshStatus($message);

            if ($result === null) {
                $this->error('SwalaSMS refused or did not answer the status check. The API key needs the sms:read permission.');

                return self::FAILURE;
            }

            $updated += (int) $result;
        }

        $this->info("Checked {$messages->count()} SMS, updated {$updated}.");

        return self::SUCCESS;
    }
}
