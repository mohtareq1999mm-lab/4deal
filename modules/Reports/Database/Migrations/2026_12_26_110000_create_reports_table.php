<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Epic 9 D17, D18: a user's report of an ad. The handling columns (outcome, Admin, note, time) stay null until an Admin
 * handles it. `open_key` is 1 while the report is open and null after, so the unique key allows one open report per user
 * per ad, however many handled ones there are, even when two requests arrive at once.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ad_id')->constrained('ads')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('report_reason_id')->constrained('report_reasons')->restrictOnDelete();
            $table->text('note')->nullable();
            $table->string('status', 20);
            $table->unsignedTinyInteger('open_key')->nullable()->storedAs("CASE WHEN status = 'open' THEN 1 ELSE NULL END");
            $table->string('outcome', 20)->nullable();
            $table->foreignId('handled_by_admin_id')->nullable()->constrained('admins')->nullOnDelete();
            $table->text('admin_note')->nullable();
            $table->timestamp('handled_at')->nullable();
            $table->timestamps();

            $table->unique(['ad_id', 'user_id', 'open_key']);
            $table->index(['status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reports');
    }
};
