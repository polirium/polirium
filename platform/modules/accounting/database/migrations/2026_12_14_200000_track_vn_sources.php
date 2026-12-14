<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        Schema::table('vn_entries', function (Blueprint $table) {
            $table->string('source_key', 64)->nullable()->unique();
            $table->string('source_hash', 64)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('vn_entries', function (Blueprint $table) {
            $table->dropUnique(['source_key']);
            $table->dropColumn(['source_key', 'source_hash']);
        });
    }
};
