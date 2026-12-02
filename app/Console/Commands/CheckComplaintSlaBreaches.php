<?php

namespace App\Console\Commands;

use App\Services\NotificationDispatchService;
use Illuminate\Console\Command;

class CheckComplaintSlaBreaches extends Command
{
    protected $signature = 'complaints:check-sla-breaches';

    protected $description = 'Notify admins of unresolved complaints whose SLA due timestamp has passed.';

    public function handle(NotificationDispatchService $dispatcher): int
    {
        $count = $dispatcher->checkAndNotifySlaBreaches();

        $this->info("Processed {$count} SLA breach notification(s).");

        return self::SUCCESS;
    }
}
