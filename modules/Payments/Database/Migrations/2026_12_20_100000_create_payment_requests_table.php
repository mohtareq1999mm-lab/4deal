<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payment_requests', function (Blueprint $table) {
            $table->id();
            // Payment records are never deleted (D22), so no cascade on the user.
            $table->foreignId('user_id')->constrained();
            $table->foreignId('package_id')->constrained();
            $table->string('status', 20);
            // Frozen at submission (D6, D7): the package terms and a copy of the payment method.
            $table->json('package_snapshot');
            $table->string('method_id', 36);
            $table->json('method');
            $table->unsignedInteger('price');
            $table->unsignedInteger('discount')->default(0);
            $table->unsignedInteger('total');
            $table->string('proof_path');
            $table->timestamps();

            $table->index(['user_id', 'package_id', 'status']);
            $table->index(['user_id', 'id']);
            $table->index(['status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_requests');
    }
};
