<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('packages', function (Blueprint $table) {
            $table->id();
            $table->json('name');
            $table->unsignedInteger('price');
            $table->unsignedInteger('ads_count');
            $table->unsignedInteger('period_days');
            $table->boolean('is_on_sale')->default(true);
            $table->unsignedInteger('home_page_slots')->default(0);
            $table->boolean('top_of_category')->default(false);
            $table->boolean('related_ads')->default(false);
            $table->json('unlocked_category_ids');
            $table->unsignedTinyInteger('max_images_per_ad')->nullable();
            $table->unsignedTinyInteger('max_videos_per_ad')->nullable();
            $table->json('ad_limits')->nullable();
            $table->timestamps();

            $table->index(['is_on_sale', 'price', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('packages');
    }
};
