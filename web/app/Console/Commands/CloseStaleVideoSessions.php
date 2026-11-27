<?php

namespace App\Console\Commands;

use App\Services\Video\VideoService;
use Illuminate\Console\Command;

class CloseStaleVideoSessions extends Command
{
    protected $signature = 'video:close-stale';

    protected $description = 'End video sessions left Active long after the appointment finished (appointment status is not changed)';

    public function handle(VideoService $video): int
    {
        $count = $video->closeStale();
        $this->info("Closed {$count} stale video session(s).");

        return self::SUCCESS;
    }
}
