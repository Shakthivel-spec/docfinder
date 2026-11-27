<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Gateway payments. `order_id` (existing) holds PhonePe's orderId; `merchant_order_id` is OUR unique id for one
     * payment attempt (an appointment can have several attempts, only one can ever be paid).
     * `payment_events` is the secure transaction/webhook log: redacted request/response summaries, never secrets.
     */
    public function up(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->string('merchant_order_id', 63)->nullable()->unique()->after('order_id');
            $table->foreignId('patient_id')->nullable()->after('appointment_id')->constrained('users')->nullOnDelete();
            $table->foreignId('hospital_id')->nullable()->after('patient_id')->constrained('hospitals')->nullOnDelete();
            $table->string('channel', 8)->nullable()->after('provider'); // app | web
            $table->string('gateway_state', 24)->nullable();              // PENDING | COMPLETED | FAILED (as PhonePe reports)
            $table->string('failure_code', 64)->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('verified_at')->nullable();
            $table->timestamp('last_checked_at')->nullable();
            $table->string('refund_merchant_id', 63)->nullable()->unique();
            $table->unsignedInteger('refund_amount')->nullable();
            $table->string('refund_reason')->nullable();
            $table->timestamp('refunded_at')->nullable();
            $table->index(['status', 'created_at']);
        });

        Schema::create('payment_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payment_id')->nullable()->constrained('payments')->nullOnDelete();
            // initiate | status | webhook | refund | refund_status | reconcile
            $table->string('type', 24)->index();
            $table->string('source', 12);          // api | webhook | scheduler | admin
            $table->boolean('ok')->default(true);
            $table->unsignedSmallInteger('http_status')->nullable();
            $table->string('summary', 500)->nullable();
            $table->json('data')->nullable();      // redacted
            $table->timestamp('created_at')->useCurrent()->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_events');
        Schema::table('payments', function (Blueprint $table) {
            $table->dropIndex(['status', 'created_at']);
            $table->dropConstrainedForeignId('hospital_id');
            $table->dropConstrainedForeignId('patient_id');
            $table->dropColumn(['merchant_order_id', 'channel', 'gateway_state', 'failure_code', 'expires_at', 'verified_at',
                'last_checked_at', 'refund_merchant_id', 'refund_amount', 'refund_reason', 'refunded_at']);
        });
    }
};
