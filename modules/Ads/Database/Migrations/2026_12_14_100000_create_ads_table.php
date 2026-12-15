<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ads', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('category_id')->constrained('categories')->restrictOnDelete();
            $table->foreignId('area_id')->constrained('locations')->restrictOnDelete();
            $table->string('status', 20)->default('pending');
            $table->string('source', 20)->default('free');
            $table->string('title', 120);
            $table->text('description');
            $table->unsignedInteger('price')->nullable();
            $table->string('phone', 13)->nullable();
            $table->string('whatsapp', 13)->nullable();
            $table->boolean('show_phone')->default(true);
            $table->boolean('show_whatsapp')->default(true);
            $table->timestamp('published_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->string('status_before_suspension', 20)->nullable();
            $table->string('suspension_mode', 20)->nullable();
            $table->text('suspension_reason')->nullable();
            $table->unsignedTinyInteger('correction_count')->default(0);
            $table->text('rejection_reason')->nullable();
            $table->foreignId('replaced_by_id')->nullable()->constrained('ads')->nullOnDelete();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index('status');
            $table->index(['status', 'expires_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ads');
    }
};
