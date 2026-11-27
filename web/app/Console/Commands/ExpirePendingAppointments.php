<?php

namespace App\Console\Commands;

use App\Services\BookingService;
use Illuminate\Console\Command;

class ExpirePendingAppointments extends Command
{
    protected $signature = 'appointments:expire-pending';

    protected $description = 'Release unpaid slot reservations whose payment hold has lapsed';

    public function handle(BookingService $bookings, \App\Services\Payments\PaymentService $payments): int
    {
        // A payment made just before the hold lapsed must confirm the appointment, not be refunded after it expires.
        if ($payments->isEnabled()) {
            $payments->reconcile();
        }

        $count = $bookings->expirePending();
        $this->info("Expired {$count} pending reservation(s).");

        return self::SUCCESS;
    }
}
