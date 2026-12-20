<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ads', function (Blueprint $table) {
            /** The place in the Admin's pinned block (null: not pinned); the lowest number is first (Epic 8 D5). */
            $table->unsignedInteger('queue_pin_position')->nullable()->after('queue_position');
        });

        Schema::table('category_queues', function (Blueprint $table) {
            /** When the current turn started, for the Admin queue screen (D4). */
            $table->timestamp('turn_started_at')->nullable()->after('first_ad_id');
        });
    }

    public function down(): void
    {
        Schema::table('category_queues', function (Blueprint $table) {
            $table->dropColumn('turn_started_at');
        });

        Schema::table('ads', function (Blueprint $table) {
            $table->dropColumn('queue_pin_position');
        });
    }
};
