<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * D34: a press on "show number", "call" or "WhatsApp".
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ad_contact_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ad_id')->constrained('ads')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('type', 20);
            $table->timestamp('created_at')->useCurrent();

            $table->index(['ad_id', 'type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ad_contact_events');
    }
};
