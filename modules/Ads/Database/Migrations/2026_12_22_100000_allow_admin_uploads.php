<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Epic 8 D19: an Admin uploads home banners through the same presigned flow, so an upload belongs to a user or to an Admin.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('media_uploads', function (Blueprint $table) {
            $table->unsignedBigInteger('user_id')->nullable()->change();
            $table->foreignId('admin_id')->nullable()->after('user_id')->constrained('admins')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('media_uploads', function (Blueprint $table) {
            $table->dropConstrainedForeignId('admin_id');
        });
    }
};
