<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('subscriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('package_id')->constrained();
            $table->string('source', 20);
            $table->string('status', 20);
            $table->dateTime('starts_at')->nullable();
            $table->dateTime('ends_at')->nullable();
            // Every package value and right, copied at grant: editing the package never changes a subscription (D4).
            $table->json('name');
            $table->unsignedInteger('price');
            $table->unsignedInteger('ads_count');
            $table->unsignedInteger('period_days');
            $table->unsignedInteger('home_page_slots')->default(0);
            $table->boolean('top_of_category')->default(false);
            $table->boolean('related_ads')->default(false);
            $table->json('unlocked_category_ids');
            $table->unsignedTinyInteger('max_images_per_ad')->nullable();
            $table->unsignedTinyInteger('max_videos_per_ad')->nullable();
            $table->json('ad_limits')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'id']);
            $table->index(['status', 'starts_at']);
            $table->index(['status', 'ends_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('subscriptions');
    }
};
