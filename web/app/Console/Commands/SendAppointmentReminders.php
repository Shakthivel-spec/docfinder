<?php

namespace App\Console\Commands;

use App\Services\ReminderService;
use Illuminate\Console\Command;

class SendAppointmentReminders extends Command
{
    protected $signature = 'appointments:send-reminders';

    protected $description = 'Queue the 30-minute, 10-minute and start-time reminders for confirmed appointments (run every minute)';

    public function handle(ReminderService $reminders): int
    {
        foreach ($reminders->sendDue() as $kind => $count) {
            $this->line("{$kind}: {$count}");
        }

        return self::SUCCESS;
    }
}
