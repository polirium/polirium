<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('vn_operations', function (Blueprint $t) {
            $t->id();
            $t->foreignId('book_id')->constrained('vn_books');
            $t->foreignId('entry_id')->unique()->constrained('vn_entries');
            $t->string('type', 16);
            $t->string('code', 36);
            $t->date('date');
            $t->json('details');
            $t->index(['book_id','type','code']);
        });
        Schema::create('vn_invoice_attempts', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('branch_id');
            $t->unsignedBigInteger('payment_id');
            $t->uuid('uuid')->unique();
            $t->string('digest',64);
            $t->string('status',16);
            $t->unsignedBigInteger('actor');
            $t->timestamps();
            $t->unique(['branch_id','payment_id']);
        });
    }

    public function down(): void
    {
        foreach (['vn_invoice_attempts','vn_operations'] as $table) {
            if (Schema::hasTable($table) && \Illuminate\Support\Facades\DB::table($table)->exists()) {
                throw new RuntimeException('Không thể gỡ bảng còn lịch sử kế toán hoặc yêu cầu hóa đơn.');
            }
        }
        Schema::dropIfExists('vn_invoice_attempts');
        Schema::dropIfExists('vn_operations');
    }
};
