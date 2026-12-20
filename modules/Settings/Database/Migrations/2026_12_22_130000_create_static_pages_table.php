<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Epic 8 D12: the fixed static pages (about, contact, faq). Each has one draft and one published copy, no history;
 * both are translatable Markdown (`ar` required, `en` optional). The rows are inserted here so a fresh install and an
 * existing database both have them.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('static_pages', function (Blueprint $table) {
            $table->id();
            $table->string('key', 20)->unique();
            $table->json('draft')->nullable();
            $table->json('published')->nullable();
            $table->timestamp('published_at')->nullable();
            $table->timestamps();
        });

        foreach (['about', 'contact', 'faq'] as $key) {
            DB::table('static_pages')->insert(['key' => $key, 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('static_pages');
    }
};
