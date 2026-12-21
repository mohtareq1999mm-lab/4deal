<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ads', function (Blueprint $table) {
            // Epic 9 D9: the number of approved reviews, recomputed in full with good_review_count and rating_average.
            $table->unsignedInteger('review_count')->default(0)->after('show_on_home_page');
        });
    }

    public function down(): void
    {
        Schema::table('ads', function (Blueprint $table) {
            $table->dropColumn('review_count');
        });
    }
};
