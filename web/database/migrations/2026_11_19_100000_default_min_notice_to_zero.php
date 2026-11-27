<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Same-day booking: with a 60-minute minimum notice a patient at 7:40 AM could not take the 8:00 AM slot (the first bookable
 * one was 9:00). The platform default is now 0, so the first slot that starts after "now" is offered. Deployments that still
 * hold the old factory value (60, stored when settings were first saved) are moved to 0; any value an administrator chose on
 * purpose (anything but 60) is left alone.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('settings')->where('key', 'min_notice_minutes')->whereIn('value', ['60', 60])->update(['value' => '0']);
        \Illuminate\Support\Facades\Cache::forget('doctorapp.settings');
    }

    public function down(): void
    {
        // Intentionally empty: the previous value was a factory default, not data worth restoring.
    }
};
