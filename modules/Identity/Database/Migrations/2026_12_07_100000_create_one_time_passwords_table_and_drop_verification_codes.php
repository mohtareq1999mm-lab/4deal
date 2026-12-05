<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Cut-over to spatie/laravel-one-time-passwords (ADR 0009). Codes live 10 minutes, so open codes are not copied:
 * anyone mid-flow asks for a new code. Only the Identity code service used verification_codes.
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

        Schema::dropIfExists('verification_codes');
    }

    public function down(): void
    {
        Schema::create('verification_codes', function (Blueprint $table) {
            $table->id();
            $table->string('email')->index();
            $table->string('purpose', 40);
            $table->string('challenge_id', 64)->nullable()->unique();
            $table->string('code_hmac', 64);
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->timestamp('expires_at');
            $table->timestamp('consumed_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamps();
        });

        Schema::dropIfExists('one_time_passwords');
    }
};
