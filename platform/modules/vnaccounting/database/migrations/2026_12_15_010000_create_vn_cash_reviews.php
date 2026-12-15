<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('vn_cash_reviews',function (Blueprint $t) {
            $t->id();
            $t->foreignId('period_id')->constrained('vn_periods');
            $t->string('account',16);
            $t->string('reference',100);
            $t->string('balance',32);
            $t->string('fingerprint',64);
            $t->string('file_hash',64)->nullable();
            $t->unsignedBigInteger('created_by');
            $t->timestamp('created_at');
            $t->unsignedBigInteger('approved_by')->nullable();
            $t->timestamp('approved_at')->nullable();
            $t->index(['period_id','account']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vn_cash_reviews');
    }
};
