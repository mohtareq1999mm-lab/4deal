<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('home_placements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ad_id')->constrained('ads')->cascadeOnDelete();
            /** The subscription a paid placement ends with; null for an Admin override (Epic 8 D9). */
            $table->foreignId('subscription_id')->nullable()->constrained('subscriptions')->nullOnDelete();
            $table->timestamp('starts_at');
            $table->timestamp('ends_at');
            /** The lowest number shows first; a new placement gets 0 and so goes first until the Admin reorders (D9). */
            $table->integer('position')->default(0);
            $table->boolean('is_override')->default(false);
            $table->foreignId('created_by_admin_id')->nullable()->constrained('admins')->nullOnDelete();
            $table->timestamp('ended_at')->nullable();
            $table->timestamps();

            $table->index(['ad_id', 'ended_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('home_placements');
    }
};
