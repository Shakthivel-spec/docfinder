<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * 2026-11-17 client round:
     *  - appointment_time_changes: every Super Admin time override (old and new time, who, when, why).
     *  - support_requests / support_messages: patient and doctor support conversations tied to an appointment.
     *  - appointment_reminders: one row per reminder (30 min, 10 min, start) with its processing status, so a reminder is
     *    scheduled, tracked, retried, cancelled and rescheduled explicitly rather than only inferred from a timestamp.
     *  - appointments.*_checked_in_at: who has checked in for the consultation (Web and Mobile share these).
     *  - notification_logs.appointment_id: delivery results can be listed per appointment.
     *  - social_identities: a Google / Microsoft account linked to a Doctor Around user (stops duplicate accounts and
     *    survives an email change at the provider).
     */
    public function up(): void
    {
        Schema::create('appointment_time_changes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('appointment_id')->constrained()->cascadeOnDelete();
            $table->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('old_starts_at');
            $table->timestamp('old_ends_at');
            $table->unsignedSmallInteger('old_duration_minutes');
            $table->timestamp('new_starts_at');
            $table->timestamp('new_ends_at');
            $table->unsignedSmallInteger('new_duration_minutes');
            $table->text('remarks');
            $table->unsignedBigInteger('support_request_id')->nullable()->index();
            $table->string('ip_address', 45)->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['appointment_id', 'id']);
        });

        Schema::create('support_requests', function (Blueprint $table) {
            $table->id();
            $table->string('reference', 16)->unique();
            $table->foreignId('requester_id')->constrained('users')->cascadeOnDelete();
            $table->string('requester_role', 16); // patient | doctor
            $table->foreignId('appointment_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('hospital_id')->nullable()->constrained('hospitals')->nullOnDelete();
            $table->string('category', 40);
            $table->string('subject', 160);
            $table->string('status', 24)->default('open'); // open | in_progress | waiting_for_user | resolved | closed
            $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('last_message_at')->nullable()->index();
            $table->timestamp('requester_read_at')->nullable();
            $table->timestamp('staff_read_at')->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();
            $table->index(['status', 'last_message_at']);
            $table->index(['requester_id', 'last_message_at']);
            $table->index('appointment_id');
        });

        Schema::create('support_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('support_request_id')->constrained()->cascadeOnDelete();
            $table->foreignId('sender_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('sender_type', 12); // requester | staff | system
            $table->text('body'); // encrypted at rest (App\Casts\EncryptedText)
            $table->timestamp('created_at')->useCurrent();
            $table->index(['support_request_id', 'id']);
        });

        Schema::create('appointment_reminders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('appointment_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 24);                 // reminder_30m | reminder_10m | reminder_start
            $table->timestamp('scheduled_for')->index(); // the instant this reminder is due (UTC)
            $table->string('status', 16)->default('scheduled'); // scheduled | queued | sent | failed | cancelled
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->timestamp('queued_at')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->text('last_error')->nullable();
            $table->string('cancel_reason', 64)->nullable();
            $table->timestamps();
            $table->unique(['appointment_id', 'kind', 'scheduled_for']);
            $table->index(['status', 'scheduled_for']);
        });

        Schema::table('appointments', function (Blueprint $table) {
            $table->timestamp('patient_checked_in_at')->nullable()->after('reminder_start_sent_at');
            $table->timestamp('doctor_checked_in_at')->nullable()->after('patient_checked_in_at');
            $table->unsignedSmallInteger('time_override_count')->default(0)->after('reschedule_count');
        });

        Schema::table('notification_logs', function (Blueprint $table) {
            $table->unsignedBigInteger('appointment_id')->nullable()->after('user_id')->index();
        });

        Schema::create('social_identities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('provider', 16);          // google | microsoft
            $table->string('provider_user_id', 191); // the provider's stable "sub" (never the email)
            $table->string('email', 191)->nullable();
            $table->timestamp('last_login_at')->nullable();
            $table->timestamps();
            $table->unique(['provider', 'provider_user_id']);
            $table->unique(['user_id', 'provider']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('social_identities');
        Schema::table('notification_logs', fn (Blueprint $t) => $t->dropColumn('appointment_id'));
        Schema::table('appointments', fn (Blueprint $t) => $t->dropColumn(['patient_checked_in_at', 'doctor_checked_in_at', 'time_override_count']));
        Schema::dropIfExists('appointment_reminders');
        Schema::dropIfExists('support_messages');
        Schema::dropIfExists('support_requests');
        Schema::dropIfExists('appointment_time_changes');
    }
};
