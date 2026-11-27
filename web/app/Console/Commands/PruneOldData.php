<?php

namespace App\Console\Commands;

use App\Models\AuditLog;
use App\Models\NotificationLog;
use App\Services\SettingsService;
use Illuminate\Console\Command;

/** Enforces the admin-configured retention periods (0 = keep forever). */
class PruneOldData extends Command
{
    protected $signature = 'retention:prune';

    protected $description = 'Delete delivery logs and audit entries older than the configured retention period';

    public function handle(SettingsService $settings): int
    {
        $rules = [
            'retention_notification_logs_days' => [NotificationLog::class, 'notification logs'],
            'retention_audit_logs_days' => [AuditLog::class, 'audit entries'],
        ];

        foreach ($rules as $setting => [$model, $label]) {
            $days = $settings->int($setting);
            if ($days <= 0) {
                $this->line("Keeping {$label} indefinitely.");

                continue;
            }

            $deleted = $model::where('created_at', '<', now()->subDays($days))->delete();
            $this->info("Deleted {$deleted} {$label} older than {$days} days.");
        }

        return self::SUCCESS;
    }
}
