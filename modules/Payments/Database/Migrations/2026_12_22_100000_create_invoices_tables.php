<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One row per Cairo year; locked inside the approval transaction so numbers have no gaps (D11).
        Schema::create('invoice_counters', function (Blueprint $table) {
            $table->unsignedSmallInteger('year')->primary();
            $table->unsignedInteger('last_number')->default(0);
        });

        // The frozen copy of what the PDF shows (D10, D23). Nothing but `pdf_path` is ever updated after issue.
        Schema::create('invoices', function (Blueprint $table) {
            $table->id();
            $table->string('number', 20)->unique();
            // Payment records are never deleted (D22), so no cascade.
            $table->foreignId('user_id')->constrained();
            $table->foreignId('payment_request_id')->unique()->constrained();
            $table->foreignId('subscription_id')->constrained();
            $table->string('user_name');
            $table->string('user_email')->nullable();
            $table->string('user_mobile', 30)->nullable();
            $table->json('package_name');
            $table->unsignedInteger('ads_count');
            $table->unsignedInteger('period_days');
            $table->json('method_name');
            $table->unsignedInteger('price');
            $table->unsignedInteger('discount')->default(0);
            $table->unsignedInteger('total');
            $table->string('locale', 5);
            $table->string('signature_path')->nullable();
            $table->timestamp('issued_at');
            $table->string('pdf_path')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('invoices');
        Schema::dropIfExists('invoice_counters');
    }
};
