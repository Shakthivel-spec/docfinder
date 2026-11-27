<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Additive: an audit trail of who did what in a consultation room (the per-role timestamps on
 * video_sessions only keep the latest join/leave), and why a session ended.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('video_session_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('video_session_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            // token_issued | joined | left | reconnected | ended | closed_stale
            $table->string('type', 24);
            // web | android | ios | system
            $table->string('client', 12)->default('web');
            $table->json('meta')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['video_session_id', 'created_at']);
        });

        Schema::table('video_sessions', function (Blueprint $table) {
            // doctor_ended | stale (closed by the scheduler)
            $table->string('end_reason', 24)->nullable()->after('duration_seconds');
        });
    }

    public function down(): void
    {
        Schema::table('video_sessions', function (Blueprint $table) {
            $table->dropColumn('end_reason');
        });
        Schema::dropIfExists('video_session_events');
    }
};
