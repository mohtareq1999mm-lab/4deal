<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The request and the invoice freeze the coupon code and the discount type and value (Epic 6, D8). Null when no coupon was used.
     */
    public function up(): void
    {
        foreach (['payment_requests', 'invoices'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table) {
                $table->foreignId('coupon_id')->nullable()->constrained('coupons');
                $table->string('coupon_code', 15)->nullable();
                $table->string('coupon_discount_type', 10)->nullable();
                $table->unsignedInteger('coupon_discount_value')->nullable();
            });
        }
    }

    public function down(): void
    {
        foreach (['payment_requests', 'invoices'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table) {
                $table->dropConstrainedForeignId('coupon_id');
                $table->dropColumn(['coupon_code', 'coupon_discount_type', 'coupon_discount_value']);
            });
        }
    }
};
