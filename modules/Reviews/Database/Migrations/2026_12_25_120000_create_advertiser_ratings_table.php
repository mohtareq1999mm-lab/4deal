<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Epic 9 D10: one row per advertiser, recomputed in full from the approved reviews that have advertiser stars.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('advertiser_ratings', function (Blueprint $table) {
            $table->foreignId('advertiser_id')->primary()->constrained('users')->cascadeOnDelete();
            $table->decimal('average', 3, 2)->default(0);
            $table->unsignedInteger('count')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('advertiser_ratings');
    }
};
