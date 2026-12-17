<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A full-discount request (total 0) has no payment method and no proof, so its invoice has no method name (Epic 6, D13).
     */
    public function up(): void
    {
        Schema::table('payment_requests', function (Blueprint $table) {
            $table->string('method_id', 36)->nullable()->change();
            $table->json('method')->nullable()->change();
            $table->string('proof_path')->nullable()->change();
        });

        Schema::table('invoices', function (Blueprint $table) {
            $table->json('method_name')->nullable()->change();
        });
    }

    /**
     * Fails while a row without a method exists: payment records are never deleted (D22), so they are not dropped here.
     */
    public function down(): void
    {
        Schema::table('payment_requests', function (Blueprint $table) {
            $table->string('method_id', 36)->nullable(false)->change();
            $table->json('method')->nullable(false)->change();
            $table->string('proof_path')->nullable(false)->change();
        });

        Schema::table('invoices', function (Blueprint $table) {
            $table->json('method_name')->nullable(false)->change();
        });
    }
};
