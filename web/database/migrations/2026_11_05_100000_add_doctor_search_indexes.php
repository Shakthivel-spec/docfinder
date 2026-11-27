<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Indexes for the patient doctor search (GET /api/v1/doctors): every list filters on approval_status and usually
 * on specialty_id, then sorts by name, experience or fee; the joined users table is filtered by status and sorted
 * by name. The existing (specialty_id, approval_status) index cannot serve the sorts.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('doctor_profiles', function (Blueprint $table) {
            $table->index(['approval_status', 'specialty_id', 'experience_years'], 'doctor_profiles_search_experience_idx');
            $table->index(['approval_status', 'consultation_fee'], 'doctor_profiles_search_fee_idx');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->index(['status', 'name'], 'users_status_name_idx');
        });
    }

    public function down(): void
    {
        Schema::table('doctor_profiles', function (Blueprint $table) {
            $table->dropIndex('doctor_profiles_search_experience_idx');
            $table->dropIndex('doctor_profiles_search_fee_idx');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex('users_status_name_idx');
        });
    }
};
