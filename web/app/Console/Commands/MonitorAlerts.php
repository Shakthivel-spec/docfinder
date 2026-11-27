<?php

namespace App\Console\Commands;

use App\Services\MonitoringService;
use Illuminate\Console\Command;

class MonitorAlerts extends Command
{
    protected $signature = 'monitor:alerts';

    protected $description = 'Notify the platform administrators when errors, payment failures, stuck payments or the scheduler need attention';

    public function handle(MonitoringService $monitoring): int
    {
        $problems = $monitoring->problems();
        $sent = $monitoring->alert();
        $this->info(count($problems).' problem(s) found; '.$sent.' notification(s) sent.');

        return self::SUCCESS;
    }
}
