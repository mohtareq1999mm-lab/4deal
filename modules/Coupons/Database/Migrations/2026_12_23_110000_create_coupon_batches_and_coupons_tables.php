<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('coupon_batches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('partner_id')->constrained('partners');
            $table->string('name', 100);
            $table->unsignedInteger('quantity');
            $table->char('prefix', 3);
            $table->unsignedTinyInteger('digits');
            $table->string('discount_type', 10);
            $table->unsignedInteger('discount_value');
            // Cairo start of day and Cairo 23:59:59, stored in UTC (D17).
            $table->dateTime('starts_at');
            $table->dateTime('ends_at');
            $table->unsignedInteger('uses_per_coupon')->default(1);
            $table->json('package_ids');
            $table->boolean('is_disabled')->default(false);
            $table->timestamps();
        });

        Schema::create('coupons', function (Blueprint $table) {
            $table->id();
            $table->foreignId('coupon_batch_id')->constrained('coupon_batches');
            // 3 letters plus up to 12 digits; unique across the platform (D4).
            $table->string('code', 15)->unique();
            $table->boolean('is_disabled')->default(false);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('coupons');
        Schema::dropIfExists('coupon_batches');
    }
};
