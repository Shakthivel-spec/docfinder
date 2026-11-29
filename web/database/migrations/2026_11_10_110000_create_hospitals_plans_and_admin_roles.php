<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Multi-hospital model. Every doctor, hospital admin and appointment belongs to exactly one hospital; patients
     * are platform-wide (a patient can book at any active hospital). Super admins have no hospital.
     *
     * Existing data is moved into one default hospital so nothing is orphaned or becomes invisible.
     */
    public function up(): void
    {
        Schema::create('subscription_plans', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->unsignedInteger('price_monthly')->default(0); // whole currency units, 0 = free
            $table->unsignedSmallInteger('max_doctors')->nullable(); // null = unlimited
            $table->json('features')->nullable();
            $table->string('status', 16)->default('active');
            $table->timestamps();
        });

        Schema::create('hospitals', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->string('status', 16)->default('active')->index(); // active | inactive
            $table->string('email')->nullable();
            $table->string('phone', 32)->nullable();
            $table->string('address')->nullable();
            $table->string('city', 80)->nullable();
            $table->foreignId('subscription_plan_id')->nullable()->constrained('subscription_plans')->nullOnDelete();
            $table->string('subscription_status', 16)->default('trial'); // trial | active | expired | cancelled
            $table->timestamp('subscription_ends_at')->nullable();
            $table->json('settings')->nullable(); // hospital-specific overrides (e.g. default fee, notice period)
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('admin_roles', function (Blueprint $table) {
            $table->id();
            $table->string('key', 48)->unique();
            $table->string('name');
            $table->string('description')->nullable();
            $table->boolean('is_system')->default(false); // system roles can be edited but not deleted
            $table->timestamps();
        });

        Schema::create('admin_role_permission', function (Blueprint $table) {
            $table->foreignId('admin_role_id')->constrained('admin_roles')->cascadeOnDelete();
            $table->foreignId('permission_id')->constrained('permissions')->cascadeOnDelete();
            $table->primary(['admin_role_id', 'permission_id']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('hospital_id')->nullable()->after('role')->constrained('hospitals')->nullOnDelete();
            $table->foreignId('admin_role_id')->nullable()->after('hospital_id')->constrained('admin_roles')->nullOnDelete();
        });

        Schema::table('appointments', function (Blueprint $table) {
            $table->foreignId('hospital_id')->nullable()->after('doctor_id')->constrained('hospitals')->nullOnDelete();
            $table->index(['hospital_id', 'starts_at']);
        });

        // Backfill: one default hospital that owns every existing doctor, hospital admin and appointment.
        $hasData = DB::table('users')->whereIn('role', ['doctor', 'admin'])->exists() || DB::table('appointments')->exists();
        if ($hasData) {
            $hospitalId = DB::table('hospitals')->insertGetId([
                'name' => 'Doctor Around Clinic', 'slug' => 'doctorapp-clinic', 'status' => 'active',
                'subscription_status' => 'active', 'created_at' => now(), 'updated_at' => now(),
            ]);
            DB::table('users')->where('role', 'doctor')->update(['hospital_id' => $hospitalId]);
            DB::table('users')->where('role', 'admin')->where('is_super_admin', false)->update(['hospital_id' => $hospitalId]);
            DB::table('appointments')->update(['hospital_id' => $hospitalId]);
        }
    }

    public function down(): void
    {
        Schema::table('appointments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('hospital_id');
        });
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('admin_role_id');
            $table->dropConstrainedForeignId('hospital_id');
        });
        Schema::dropIfExists('admin_role_permission');
        Schema::dropIfExists('admin_roles');
        Schema::dropIfExists('hospitals');
        Schema::dropIfExists('subscription_plans');
    }
};
