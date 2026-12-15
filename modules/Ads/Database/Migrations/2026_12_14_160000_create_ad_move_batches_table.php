<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * D29: a batch move of ads, either a selection (`ad_ids`) or every ad of `source_category_id` at run time.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ad_move_batches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('admin_id')->constrained('admins')->restrictOnDelete();
            $table->foreignId('target_category_id')->constrained('categories')->restrictOnDelete();
            $table->foreignId('source_category_id')->nullable()->constrained('categories')->restrictOnDelete();
            $table->json('ad_ids')->nullable();
            $table->string('status', 20)->default('queued');
            $table->unsignedInteger('total')->default(0);
            $table->unsignedInteger('moved')->default(0);
            $table->json('failures')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ad_move_batches');
    }
};
