<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ADR 0011: the gallery belongs to the ad (`category_field_id` null); files of other images or video fields carry the
 * field id. A row holds a stored `path` or a video `link`.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ad_media', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ad_id')->constrained('ads')->cascadeOnDelete();
            $table->foreignId('category_field_id')->nullable()->constrained('category_fields')->restrictOnDelete();
            $table->foreignId('media_upload_id')->nullable()->constrained('media_uploads')->nullOnDelete();
            $table->string('kind', 10);
            $table->string('path')->nullable();
            $table->string('link')->nullable();
            $table->unsignedInteger('position')->default(0);
            $table->unsignedBigInteger('size')->nullable();
            $table->string('mime', 100)->nullable();
            $table->timestamps();

            $table->index(['ad_id', 'category_field_id', 'position']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ad_media');
    }
};
