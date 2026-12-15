<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * D37, D39: a presigned upload. `ad_id` or `ad_revision_id` records who uses the file, so one indexed lookup answers
 * "is this file still referenced?".
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('media_uploads', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('path')->unique();
            $table->string('kind', 10);
            $table->unsignedBigInteger('declared_size');
            $table->string('declared_mime', 100);
            $table->foreignId('category_field_id')->nullable()->constrained('category_fields')->nullOnDelete();
            $table->foreignId('ad_id')->nullable()->constrained('ads')->nullOnDelete();
            $table->foreignId('ad_revision_id')->nullable()->constrained('ad_revisions')->nullOnDelete();
            $table->timestamp('attached_at')->nullable();
            $table->timestamp('expires_at');
            $table->timestamps();

            $table->index(['user_id', 'attached_at']);
            $table->index('expires_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('media_uploads');
    }
};
