<?php

namespace App\Console\Commands;

use App\Services\ConsultationOverrunService;
use Illuminate\Console\Command;

class MonitorConsultations extends Command
{
    protected $signature = 'consultations:monitor';

    protected $description = 'Warn doctors whose consultation ran past its booked time and tell the next waiting patient';

    public function handle(ConsultationOverrunService $overrun): int
    {
        $result = $overrun->monitor();
        $this->info("Warned {$result['warned']} doctor(s); told {$result['delayed']} waiting patient(s).");

        return self::SUCCESS;
    }
}
