<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('specialties', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->string('slug')->unique();
            $table->text('description')->nullable();
            $table->string('icon', 40)->nullable();
            $table->string('status', 16)->default('active')->index(); // active | archived
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('customer_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->date('date_of_birth')->nullable();
            $table->string('gender', 16)->nullable();
            $table->string('profile_photo')->nullable();
            $table->string('timezone', 64)->nullable();
            $table->json('preferences')->nullable();
            $table->timestamps();
        });

        Schema::create('doctor_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('specialty_id')->constrained()->restrictOnDelete();
            $table->string('title', 32)->nullable();
            $table->string('qualifications');
            $table->unsignedSmallInteger('experience_years')->default(0);
            $table->text('bio')->nullable();
            $table->string('license_number')->nullable();
            $table->string('profile_photo')->nullable();
            $table->unsignedInteger('consultation_fee')->default(0); // whole currency units
            $table->unsignedSmallInteger('duration_minutes')->default(30);
            $table->unsignedSmallInteger('buffer_minutes')->default(0);
            $table->json('consultation_modes'); // e.g. ["video"]
            $table->boolean('can_manage_availability')->default(true);
            $table->string('approval_status', 16)->default('approved')->index();
            $table->timestamps();

            $table->index(['specialty_id', 'approval_status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('doctor_profiles');
        Schema::dropIfExists('customer_profiles');
        Schema::dropIfExists('specialties');
    }
};
