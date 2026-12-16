<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A reminder row is first a claim (`claimed_at`) and becomes delivered (`sent_at`) only when the notification
 * was sent. A claim that never delivers can be taken again after a lease, so a failed queued send is not lost.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('notification_reminders', function (Blueprint $table) {
            $table->timestamp('sent_at')->nullable()->change();
            $table->timestamp('claimed_at')->nullable()->after('milestone');
            $table->uuid('notification_id')->nullable()->index()->after('claimed_at');
        });

        DB::table('notification_reminders')->update(['claimed_at' => DB::raw('sent_at')]);
    }

    public function down(): void
    {
        DB::table('notification_reminders')->whereNull('sent_at')->delete();

        Schema::table('notification_reminders', function (Blueprint $table) {
            $table->dropColumn(['claimed_at', 'notification_id']);
            $table->timestamp('sent_at')->nullable(false)->change();
        });
    }
};
