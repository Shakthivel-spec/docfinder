<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * - video_sessions.ended_by: who ended the call (doctor | patient | system). The other side's app reads this and closes.
     * - appointments.overrun_notified_at: the consultation ran past its booked time and the doctor was warned (once).
     * - appointments.delay_notified_at / delay_minutes / estimated_start_at: the NEXT patient was told the doctor is
     *   running late, and the doctor's current estimate of when they will actually be seen.
     * Appointment status and call status stay separate: "overdue" is derived (in_progress and past ends_at), not a status.
     */
    public function up(): void
    {
        Schema::table('video_sessions', function (Blueprint $table) {
            $table->string('ended_by', 8)->nullable()->after('end_reason');
        });

        Schema::table('appointments', function (Blueprint $table) {
            $table->timestamp('overrun_notified_at')->nullable();
            $table->timestamp('delay_notified_at')->nullable();
            $table->unsignedSmallInteger('delay_minutes')->nullable();
            $table->timestamp('estimated_start_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('appointments', function (Blueprint $table) {
            $table->dropColumn(['overrun_notified_at', 'delay_notified_at', 'delay_minutes', 'estimated_start_at']);
        });
        Schema::table('video_sessions', function (Blueprint $table) {
            $table->dropColumn('ended_by');
        });
    }
};
