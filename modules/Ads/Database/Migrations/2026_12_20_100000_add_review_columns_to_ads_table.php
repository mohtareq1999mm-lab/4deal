<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ads', function (Blueprint $table) {
            // Stored for "most good reviews" sorting (Epic 7 D9); 0 until Epic 9 fills them.
            $table->unsignedInteger('good_review_count')->default(0)->after('show_on_home_page');
            $table->decimal('rating_average', 3, 2)->default(0)->after('good_review_count');
        });
    }

    public function down(): void
    {
        Schema::table('ads', function (Blueprint $table) {
            $table->dropColumn(['good_review_count', 'rating_average']);
        });
    }
};
