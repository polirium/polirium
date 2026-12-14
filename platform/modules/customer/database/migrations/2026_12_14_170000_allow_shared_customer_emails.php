<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        if (! Schema::hasIndex('customers', 'customers_email_index')) {
            Schema::table('customers', fn (Blueprint $table) => $table->index('email'));
        }
        if (Schema::hasIndex('customers', 'customers_email_unique')) {
            Schema::table('customers', fn (Blueprint $table) => $table->dropUnique('customers_email_unique'));
        }
    }

    public function down(): void
    {
        if (DB::table('customers')->whereNotNull('email')->groupBy('email')->havingRaw('COUNT(*) > 1')->exists()) {
            throw new RuntimeException('Không thể khôi phục ràng buộc duy nhất khi có khách hàng dùng chung email.');
        }
        if (! Schema::hasIndex('customers', 'customers_email_unique')) {
            Schema::table('customers', fn (Blueprint $table) => $table->unique('email'));
        }
        if (Schema::hasIndex('customers', 'customers_email_index')) {
            Schema::table('customers', fn (Blueprint $table) => $table->dropIndex('customers_email_index'));
        }
    }
};
