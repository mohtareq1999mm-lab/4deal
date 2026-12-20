<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ads', function (Blueprint $table) {
            /** The leaf category queue the ad is in (null: not in a queue) and its place: the lowest number is first (Epic 8 D1). */
            $table->unsignedBigInteger('queue_category_id')->nullable()->after('stopped_at');
            $table->bigInteger('queue_position')->nullable()->after('queue_category_id');
            /** The time of the ad's first queue entry ever; only that entry takes first place (D16). */
            $table->timestamp('queue_first_entered_at')->nullable()->after('queue_position');
            $table->index(['queue_category_id', 'queue_position']);
        });

        /** One row per leaf category: who holds first place and when that turn ends (D2, D3, D4). */
        Schema::create('category_queues', function (Blueprint $table) {
            $table->unsignedBigInteger('category_id')->primary();
            $table->unsignedBigInteger('first_ad_id')->nullable();
            $table->timestamp('turn_ends_at')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('category_queues');

        Schema::table('ads', function (Blueprint $table) {
            $table->dropIndex(['queue_category_id', 'queue_position']);
            $table->dropColumn(['queue_category_id', 'queue_position', 'queue_first_entered_at']);
        });
    }
};
