<?php

namespace App\Console\Commands;

use App\Services\LocationTrackingService;
use Illuminate\Console\Command;

class PruneLocationTrackingHistory extends Command
{
    protected $signature = 'tracking:prune';

    protected $description = 'Expire stale technician location sessions and prune location updates beyond retention days.';

    public function handle(LocationTrackingService $trackingService): int
    {
        $result = $trackingService->pruneExpiredAndHistorical();

        $this->info("Expired {$result['expired_sessions']} stale session(s) and pruned {$result['pruned_updates']} old location update(s).");

        return self::SUCCESS;
    }
}
