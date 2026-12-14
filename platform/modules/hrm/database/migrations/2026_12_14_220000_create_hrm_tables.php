<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('hr_staff', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('branch_id');
            $t->string('code', 40);
            $t->string('name', 120);
            $t->string('department', 100);
            $t->string('position', 100);
            $t->date('joined');
            $t->date('left_on')->nullable();
            $t->string('email')->nullable();
            $t->string('phone', 30)->nullable();
            $t->unsignedBigInteger('user_id')->nullable();
            $t->unique(['branch_id', 'code']);
            $t->unique(['branch_id', 'user_id']);
        });
        Schema::create('hr_records', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('branch_id');
            $t->foreignId('staff_id')->nullable()->constrained('hr_staff');
            $t->string('kind', 24);
            $t->string('ym', 7);
            $t->string('slot', 100);
            $t->json('data');
            $t->unsignedBigInteger('actor');
            $t->timestamp('updated_at');
            $t->unique(['branch_id', 'kind', 'slot']);
            $t->index(['branch_id', 'ym', 'kind']);
        });
        Schema::create('hr_runs', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('branch_id');
            $t->string('ym', 7);
            $t->string('status', 20);
            $t->json('snapshot')->nullable();
            foreach (['locked_by', 'prepared_by', 'approved_by', 'payment_by', 'accrual_id', 'payment_id'] as $col) {
                $t->unsignedBigInteger($col)->nullable();
            }
            $t->timestamp('updated_at');
            $t->unique(['branch_id', 'ym']);
        });
        Schema::create('hr_events', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('branch_id');
            $t->string('ym', 7);
            $t->string('action', 24);
            $t->unsignedBigInteger('actor');
            $t->timestamp('created_at');
            $t->string('detail')->nullable();
            $t->index(['branch_id', 'ym']);
        });
    }

    public function down(): void
    {
        foreach (['hr_events', 'hr_runs', 'hr_records', 'hr_staff'] as $table) {
            if (\Illuminate\Support\Facades\DB::table($table)->exists()) {
                throw new RuntimeException('Archive and clear HR data before rollback.');
            }
        }
        foreach (['hr_events', 'hr_runs', 'hr_records', 'hr_staff'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
