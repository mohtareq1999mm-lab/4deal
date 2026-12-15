<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * D17: a change waiting for review (edit, replace or correction). One open revision per ad.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ad_revisions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ad_id')->constrained('ads')->cascadeOnDelete();
            $table->string('type', 20);
            $table->string('status', 20)->default('open');
            $table->json('payload');
            $table->foreignId('category_id')->constrained('categories')->restrictOnDelete();
            $table->text('reason')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->foreignId('decided_by_admin_id')->nullable()->constrained('admins')->nullOnDelete();
            $table->timestamps();

            $table->index(['ad_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ad_revisions');
    }
};
