<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Two-step verification (authenticator app) for staff accounts. The secret and the recovery codes are stored encrypted / hashed. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->text('mfa_secret')->nullable();                // encrypted base32 secret
            $table->timestamp('mfa_confirmed_at')->nullable();     // set once the first code was verified: null = not enabled
            $table->text('mfa_recovery_codes')->nullable();        // encrypted JSON list of password hashes (single use)
            $table->unsignedBigInteger('mfa_last_step')->nullable(); // last accepted 30 s step: a code cannot be replayed
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['mfa_secret', 'mfa_confirmed_at', 'mfa_recovery_codes', 'mfa_last_step']);
        });
    }
};
