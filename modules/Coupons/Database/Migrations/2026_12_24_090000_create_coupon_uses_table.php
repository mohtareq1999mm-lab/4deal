<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('coupon_uses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('coupon_id')->constrained('coupons');
            $table->foreignId('user_id')->constrained('users');
            // A plain number: Coupons never reads or writes payment requests (D20).
            $table->unsignedBigInteger('payment_request_id')->index();
            // reserved, confirmed or released (D2).
            $table->string('state', 10);
            $table->dateTime('reserved_at');
            $table->dateTime('confirmed_at')->nullable();
            $table->dateTime('released_at')->nullable();
            $table->timestamps();

            $table->index(['coupon_id', 'state']);
            $table->index(['user_id', 'coupon_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('coupon_uses');
    }
};
