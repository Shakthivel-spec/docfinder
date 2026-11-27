<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * What a hospital owes the platform for its plan. Invoices are issued by the platform administrator; marking one paid
 * (after the money arrived by bank transfer, UPI or cash) extends the hospital's subscription to the end of that period.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('subscription_invoices', function (Blueprint $table) {
            $table->id();
            $table->string('number', 32)->unique();               // INV-2026-0001
            $table->foreignId('hospital_id')->constrained('hospitals')->cascadeOnDelete();
            $table->foreignId('subscription_plan_id')->nullable()->constrained('subscription_plans')->nullOnDelete();
            $table->string('plan_name');                           // the plan as billed (a later rename must not rewrite history)
            $table->date('period_start');
            $table->date('period_end');                            // inclusive
            $table->unsignedInteger('amount');                     // whole currency units
            $table->string('currency', 3)->default('INR');
            $table->string('status', 12)->default('open')->index(); // open | paid | void
            $table->date('due_date');
            $table->timestamp('paid_at')->nullable();
            $table->string('payment_method', 24)->nullable();      // bank_transfer | upi | cash | other
            $table->string('payment_reference')->nullable();
            $table->string('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['hospital_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('subscription_invoices');
    }
};
