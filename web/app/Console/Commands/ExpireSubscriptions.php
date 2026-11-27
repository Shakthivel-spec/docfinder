<?php

namespace App\Console\Commands;

use App\Services\SubscriptionBillingService;
use Illuminate\Console\Command;

class ExpireSubscriptions extends Command
{
    protected $signature = 'subscriptions:expire';

    protected $description = 'Remind hospitals whose subscription is ending and expire the ones that ended (pauses new bookings)';

    public function handle(SubscriptionBillingService $billing): int
    {
        $r = $billing->expireDue();
        $this->info("Reminded {$r['reminded']} admin(s); expired {$r['expired']} hospital subscription(s).");

        return self::SUCCESS;
    }
}
