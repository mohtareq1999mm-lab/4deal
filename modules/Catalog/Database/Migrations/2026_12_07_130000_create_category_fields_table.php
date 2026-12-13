<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('category_fields', function (Blueprint $table) {
            $table->id();
            $table->foreignId('category_id')->constrained('categories')->cascadeOnDelete();
            $table->foreignId('field_type_id')->constrained('field_types')->restrictOnDelete();
            $table->json('label');
            $table->json('placeholder')->nullable();
            $table->boolean('is_required')->default(false);
            $table->boolean('is_filterable')->default(false);
            $table->boolean('is_system')->default(false);
            $table->unsignedInteger('position')->default(0);
            $table->json('settings')->nullable();
            $table->timestamp('hidden_at')->nullable();
            $table->timestamps();

            $table->index(['category_id', 'position']);
        });

        Schema::create('category_field_options', function (Blueprint $table) {
            $table->id();
            $table->foreignId('category_field_id')->constrained('category_fields')->cascadeOnDelete();
            $table->json('name');
            $table->unsignedInteger('position')->default(0);
            $table->timestamp('hidden_at')->nullable();
            $table->timestamps();

            $table->index(['category_field_id', 'position']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('category_field_options');
        Schema::dropIfExists('category_fields');
    }
};
