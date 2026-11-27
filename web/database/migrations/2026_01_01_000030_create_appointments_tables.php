<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('appointments', function (Blueprint $table) {
            $table->id();
            $table->string('reference', 20)->unique();
            $table->foreignId('patient_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('doctor_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('specialty_id')->nullable()->constrained()->nullOnDelete();
            $table->string('mode', 16)->default('video');
            $table->dateTime('starts_at'); // UTC
            $table->dateTime('ends_at');   // UTC, = starts_at + duration (buffer is NOT included)
            $table->string('status', 24)->index();
            $table->string('payment_status', 24)->default('not_required')->index();

            // Snapshots taken at booking time so later fee/duration edits never rewrite history.
            $table->unsignedInteger('fee_amount')->default(0);
            $table->string('currency', 3)->default('INR');
            $table->unsignedSmallInteger('duration_minutes');
            $table->unsignedSmallInteger('buffer_minutes')->default(0);

            $table->text('patient_note')->nullable();
            $table->string('outcome', 24)->nullable();
            $table->text('session_note')->nullable();
            $table->string('no_show_reason')->nullable();
            $table->timestamp('completed_at')->nullable();

            $table->string('cancellation_reason')->nullable();
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('cancelled_at')->nullable();
            $table->foreignId('rescheduled_from_id')->nullable()->constrained('appointments')->nullOnDelete();
            $table->unsignedSmallInteger('reschedule_count')->default(0);
            $table->timestamp('expires_at')->nullable(); // unpaid reservation expiry

            // Client-supplied key making network retries of POST /appointments safe.
            $table->string('idempotency_key', 64)->nullable();
            // "<doctor_id>:<starts_at>" while the appointment holds its slot, NULL afterwards.
            // The UNIQUE index is a database-level backstop against double booking.
            $table->string('slot_lock', 64)->nullable()->unique();

            $table->timestamp('reminder_24h_sent_at')->nullable();
            $table->timestamp('reminder_1h_sent_at')->nullable();
            $table->timestamp('reminder_join_sent_at')->nullable();

            $table->timestamps();
            $table->softDeletes();

            $table->unique(['patient_id', 'idempotency_key']);
            $table->index(['doctor_id', 'starts_at', 'ends_at']);
            $table->index(['patient_id', 'starts_at']);
            $table->index(['status', 'expires_at']);
        });

        Schema::create('appointment_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('appointment_id')->constrained()->cascadeOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('event_type', 40);
            $table->string('old_value')->nullable();
            $table->string('new_value')->nullable();
            $table->text('note')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['appointment_id', 'created_at']);
        });

        Schema::create('video_sessions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('appointment_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('provider', 24);
            $table->string('provider_room_id', 64)->unique(); // unpredictable, never derived from ids
            $table->string('status', 16)->default('scheduled');
            // A participant can only mark themselves as joined after the server issued them a join token.
            $table->timestamp('doctor_token_issued_at')->nullable();
            $table->timestamp('patient_token_issued_at')->nullable();
            $table->timestamp('doctor_joined_at')->nullable();
            $table->timestamp('patient_joined_at')->nullable();
            $table->timestamp('doctor_left_at')->nullable();
            $table->timestamp('patient_left_at')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('ended_at')->nullable();
            $table->unsignedInteger('duration_seconds')->nullable();
            $table->timestamps();
        });

        // Payments are off by default. The table exists so a gateway can be added without re-modelling.
        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('appointment_id')->constrained()->cascadeOnDelete();
            $table->string('provider', 24);
            $table->string('order_id')->nullable()->index();
            $table->string('transaction_id')->nullable()->unique();
            $table->unsignedInteger('amount');
            $table->string('currency', 3);
            $table->string('status', 24)->index();
            $table->string('refund_status', 24)->nullable();
            $table->string('recorded_by')->nullable(); // 'gateway' | 'manual:<admin id>'
            $table->json('meta')->nullable(); // never raw card data
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payments');
        Schema::dropIfExists('video_sessions');
        Schema::dropIfExists('appointment_events');
        Schema::dropIfExists('appointments');
    }
};
