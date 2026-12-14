<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ADR 0011: one typed row per value. A multiple-choice field has one row per chosen option.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ad_field_values', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ad_id')->constrained('ads')->cascadeOnDelete();
            $table->foreignId('category_field_id')->constrained('category_fields')->restrictOnDelete();
            $table->text('value_text')->nullable();
            $table->decimal('value_number', 16, 2)->nullable();
            $table->boolean('value_boolean')->nullable();
            $table->date('value_date')->nullable();
            $table->foreignId('option_id')->nullable()->constrained('category_field_options')->restrictOnDelete();
            $table->timestamps();

            $table->index(['ad_id', 'category_field_id']);
            $table->index(['category_field_id', 'value_number']);
            $table->index(['category_field_id', 'option_id']);
            $table->index(['category_field_id', 'value_boolean']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ad_field_values');
    }
};
