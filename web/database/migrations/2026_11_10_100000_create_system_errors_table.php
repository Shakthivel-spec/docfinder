<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Server-side failures, recorded for the developer (super admin) panel only. End users never see anything from
     * this table: they get a generic message plus a short `reference` they can quote to support.
     */
    public function up(): void
    {
        Schema::create('system_errors', function (Blueprint $table) {
            $table->id();
            $table->string('reference', 16)->unique();
            $table->string('exception_class');
            $table->text('message');            // scrubbed: no bearer tokens, e-mail addresses or SQL bindings
            $table->string('location')->nullable(); // file:line relative to the app root
            $table->string('method', 8)->nullable();
            $table->string('path', 255)->nullable(); // path only, never the query string
            $table->unsignedSmallInteger('status')->default(500);
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('ip_address', 45)->nullable();
            $table->string('channel', 8)->default('api'); // api | web | console
            $table->timestamp('created_at')->useCurrent()->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('system_errors');
    }
};
