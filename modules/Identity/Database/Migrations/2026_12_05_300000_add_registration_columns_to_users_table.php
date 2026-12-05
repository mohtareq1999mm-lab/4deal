<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // Registration collects no name.
            $table->string('name')->nullable()->change();
            $table->string('mobile', 13)->nullable()->unique()->after('email');
            $table->string('status', 20)->default('active')->index()->after('password');
            $table->string('locale', 2)->default('ar')->after('status');
            $table->timestamp('activated_at')->nullable();
            $table->timestamp('tokens_valid_after')->nullable();
            $table->timestamp('pending_expires_at')->nullable()->index();
        });
    }

    public function down(): void
    {
        DB::table('users')->whereNull('name')->update(['name' => '']);

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['mobile', 'status', 'locale', 'activated_at', 'tokens_valid_after', 'pending_expires_at']);
            $table->string('name')->nullable(false)->change();
        });
    }
};
