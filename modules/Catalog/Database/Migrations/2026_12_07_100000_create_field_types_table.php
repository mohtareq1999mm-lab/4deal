<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** The first nine types are reference data. A later type adds its own migration with one insert. */
    private const KEYS = ['short_text', 'long_text', 'number', 'single_choice', 'multi_choice', 'boolean', 'date', 'images', 'video'];

    public function up(): void
    {
        Schema::create('field_types', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique();
            $table->timestamps();
        });

        $now = now();
        DB::table('field_types')->insert(array_map(fn (string $key) => ['key' => $key, 'created_at' => $now, 'updated_at' => $now], self::KEYS));
    }

    public function down(): void
    {
        Schema::dropIfExists('field_types');
    }
};
