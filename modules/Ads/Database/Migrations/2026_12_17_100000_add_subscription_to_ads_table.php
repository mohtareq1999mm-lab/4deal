<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ads', function (Blueprint $table) {
            // A paid ad (`source = subscription`) and its place in the subscription: 1, 2, ... (D3, D6). Null frees the place.
            $table->foreignId('subscription_id')->nullable()->after('source')->constrained('subscriptions')->nullOnDelete();
            $table->unsignedSmallInteger('subscription_position')->nullable()->after('subscription_id');

            $table->unique(['subscription_id', 'subscription_position']);
        });
    }

    public function down(): void
    {
        Schema::table('ads', function (Blueprint $table) {
            $table->dropForeign(['subscription_id']);
            $table->dropUnique(['subscription_id', 'subscription_position']);
            $table->dropColumn(['subscription_id', 'subscription_position']);
        });
    }
};
