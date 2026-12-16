<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ads', function (Blueprint $table) {
            // The owner's "show on home page" choice on a paid ad (D21). Only a live ad keeps it; the Ad model clears it on any stop.
            $table->boolean('show_on_home_page')->default(false)->after('subscription_position');
        });
    }

    public function down(): void
    {
        Schema::table('ads', function (Blueprint $table) {
            $table->dropColumn('show_on_home_page');
        });
    }
};
