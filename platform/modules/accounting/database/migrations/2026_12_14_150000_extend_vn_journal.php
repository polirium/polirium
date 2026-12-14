<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        Schema::table('vn_entries', function (Blueprint $table) {
            $table->unsignedBigInteger('purchase_id')->nullable()->index();
            $table->unsignedBigInteger('active_purchase_id')->nullable()->unique();
            $table->string('purchase_code')->nullable();
            $table->string('partner')->nullable();
        });
        Schema::create('vn_entry_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('entry_id')->constrained('vn_entries');
            $table->string('debit', 16);
            $table->string('credit', 16);
            $table->decimal('amount', 18, 0);
        });
    }

    public function down(): void
    {
        if (DB::table('vn_entry_lines')->exists() || DB::table('vn_entries')->whereNotNull('purchase_id')->orWhereNotNull('partner')->exists()) {
            throw new RuntimeException('Không thể gỡ cấu trúc khi còn dữ liệu sổ chi tiết.');
        }
        Schema::dropIfExists('vn_entry_lines');
        Schema::table('vn_entries', function (Blueprint $table) {
            $table->dropUnique(['active_purchase_id']);
            $table->dropIndex(['purchase_id']);
            $table->dropColumn(['purchase_id', 'active_purchase_id', 'purchase_code', 'partner']);
        });
    }
};
