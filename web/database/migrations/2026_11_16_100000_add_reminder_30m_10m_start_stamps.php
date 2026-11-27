<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Reminder tracking for the 30-minute, 10-minute and at-start-time reminders. Each column is stamped (atomically)
     * the moment that reminder is claimed, so the scheduler running every minute - or two workers racing - can never
     * send the same reminder twice. The old 24h / 1h / join stamps stay for history; they are no longer written.
     */
    public function up(): void
    {
        Schema::table('appointments', function (Blueprint $table) {
            $table->timestamp('reminder_30m_sent_at')->nullable();
            $table->timestamp('reminder_10m_sent_at')->nullable();
            $table->timestamp('reminder_start_sent_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('appointments', function (Blueprint $table) {
            $table->dropColumn(['reminder_30m_sent_at', 'reminder_10m_sent_at', 'reminder_start_sent_at']);
        });
    }
};
