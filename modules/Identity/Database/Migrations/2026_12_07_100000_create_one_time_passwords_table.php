<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Codes for spatie/laravel-one-time-passwords (ADR 0009).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('one_time_passwords', function (Blueprint $table) {
            $table->id();
            $table->string('password');
            $table->text('origin_properties')->nullable();
            $table->dateTime('expires_at')->index();
            $table->morphs('authenticatable');
            $table->string('purpose', 40);
            $table->string('email')->nullable()->index();
            $table->string('challenge_id', 64)->nullable()->unique();
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->timestamps();

            $table->index(['authenticatable_type', 'authenticatable_id', 'purpose'], 'one_time_passwords_owner_purpose_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('one_time_passwords');
    }
};
