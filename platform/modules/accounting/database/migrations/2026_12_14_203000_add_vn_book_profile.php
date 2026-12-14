<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        Schema::table('vn_books', function (Blueprint $table) {
            $table->json('profile')->nullable();
        });
    }

    public function down(): void
    {
        if (\Illuminate\Support\Facades\DB::table('vn_books')->whereNotNull('profile')->exists()) {
            throw new RuntimeException('Export and clear book profiles before rolling back.');
        }
        Schema::table('vn_books', fn (Blueprint $table) => $table->dropColumn('profile'));
    }
};
