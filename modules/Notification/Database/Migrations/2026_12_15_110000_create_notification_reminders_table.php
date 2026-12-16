<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * E11-04: one row per (subject, milestone). The unique key is what makes a reminder send once.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notification_reminders', function (Blueprint $table) {
            $table->id();
            $table->string('subject_type');
            $table->string('subject_id');
            $table->string('milestone');
            $table->timestamp('sent_at');
            $table->unique(['subject_type', 'subject_id', 'milestone']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notification_reminders');
    }
};
