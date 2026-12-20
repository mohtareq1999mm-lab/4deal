<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Epic 8 D10: the home page sections. `content` is the translatable text of the type (banner alt text, slider title,
 * Markdown of a text block). `single_type` holds the type for a section the page may have only once, so the database
 * refuses a second one.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('home_sections', function (Blueprint $table) {
            $table->id();
            $table->string('type', 20);
            $table->string('single_type', 20)->nullable()->unique();
            $table->unsignedInteger('position');
            $table->boolean('is_hidden')->default(false);
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->json('content')->nullable();
            $table->string('link', 2048)->nullable();
            $table->foreignId('media_upload_id')->nullable()->constrained('media_uploads')->nullOnDelete();
            $table->json('category_ids')->nullable();
            $table->timestamps();

            $table->index('position');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('home_sections');
    }
};
