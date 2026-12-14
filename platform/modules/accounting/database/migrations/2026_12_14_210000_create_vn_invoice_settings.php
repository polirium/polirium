<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        Schema::create('vn_invoice_settings', function (Blueprint $table) {
            $table->unsignedBigInteger('branch_id')->primary();
            $table->string('provider', 20);
            $table->string('environment', 12);
            $table->string('tax_id', 30);
            $table->string('template', 60);
            $table->string('series', 30);
            $table->string('account', 150);
            $table->text('credential')->nullable();
            $table->unsignedBigInteger('updated_by');
            $table->timestamp('updated_at');
        });
    }

    public function down(): void
    {
        if (\Illuminate\Support\Facades\DB::table('vn_invoice_settings')->exists()) {
            throw new RuntimeException('Export and clear invoice settings before rollback.');
        }
        Schema::dropIfExists('vn_invoice_settings');
    }
};
