<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * - Message muting: a doctor can silence message notifications for everything (doctor_profiles.messages_muted) or for
     *   one conversation (conversations.doctor_muted / patient_muted). Messages are still delivered and counted as unread;
     *   only the push is suppressed. Patients can always write.
     * - users.profile_photo: administrators have no doctor/patient profile row to keep a photo on.
     */
    public function up(): void
    {
        Schema::table('doctor_profiles', function (Blueprint $table) {
            $table->boolean('messages_muted')->default(false);
        });

        Schema::table('conversations', function (Blueprint $table) {
            $table->boolean('doctor_muted')->default(false);
            $table->boolean('patient_muted')->default(false);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->string('profile_photo')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('profile_photo'));
        Schema::table('conversations', fn (Blueprint $table) => $table->dropColumn(['doctor_muted', 'patient_muted']));
        Schema::table('doctor_profiles', fn (Blueprint $table) => $table->dropColumn('messages_muted'));
    }
};
