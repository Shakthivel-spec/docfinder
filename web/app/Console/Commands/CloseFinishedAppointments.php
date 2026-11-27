<?php

namespace App\Console\Commands;

use App\Services\BookingService;
use Illuminate\Console\Command;

class CloseFinishedAppointments extends Command
{
    protected $signature = 'appointments:close-finished';

    protected $description = 'Complete video appointments whose call is over, and mark ones nobody joined as no-show, an hour after the booked end';

    public function handle(BookingService $bookings): int
    {
        $result = $bookings->closeFinished();
        $this->info("Completed {$result['completed']}; marked {$result['no_show']} as no-show.");

        return self::SUCCESS;
    }
}
