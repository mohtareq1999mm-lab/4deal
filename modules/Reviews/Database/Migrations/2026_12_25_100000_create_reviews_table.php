<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Epic 9 D2 to D6, D10, D11: one review per user per ad. `ad_id`, `ad_stars` and `comment` are nullable because a purged ad
 * clears them (D11) while the advertiser id and advertiser stars stay for the advertiser rating (D10).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ad_id')->nullable()->constrained('ads')->nullOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('advertiser_id')->constrained('users')->cascadeOnDelete();
            $table->unsignedTinyInteger('ad_stars')->nullable();
            $table->unsignedTinyInteger('advertiser_stars')->nullable();
            $table->text('comment')->nullable();
            $table->string('status', 20);
            $table->string('rejection_reason', 500)->nullable();
            $table->timestamps();

            $table->unique(['ad_id', 'user_id']);
            $table->index(['status', 'created_at']);
            $table->index(['advertiser_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reviews');
    }
};
