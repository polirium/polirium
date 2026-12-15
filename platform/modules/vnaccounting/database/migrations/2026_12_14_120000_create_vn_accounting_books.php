<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        Schema::create('vn_books', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('branch_id');
            $table->unsignedSmallInteger('year');
            $table->string('entity');
            $table->string('regime', 12);
            $table->unsignedBigInteger('created_by');
            $table->timestamp('created_at');
            $table->unique(['branch_id', 'year']);
        });

        Schema::create('vn_periods', function (Blueprint $table) {
            $table->id();
            $table->foreignId('book_id')->constrained('vn_books');
            $table->unsignedTinyInteger('month');
            $table->unsignedBigInteger('closed_by')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->unique(['book_id', 'month']);
        });

        Schema::create('vn_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('period_id')->constrained('vn_periods');
            $table->string('reference', 64);
            $table->date('date');
            $table->string('description');
            $table->string('kind', 24);
            $table->decimal('amount', 18, 0);
            $table->string('debit', 16)->nullable();
            $table->string('credit', 16)->nullable();
            $table->unsignedBigInteger('sale_id')->nullable()->index();
            $table->unsignedBigInteger('active_sale_id')->nullable()->unique();
            $table->foreignId('reversal_of')->nullable()->unique()->constrained('vn_entries');
            $table->unsignedBigInteger('created_by');
            $table->timestamp('created_at');
            $table->unsignedBigInteger('posted_by')->nullable();
            $table->timestamp('posted_at')->nullable();
            $table->unsignedBigInteger('discarded_by')->nullable();
            $table->timestamp('discarded_at')->nullable();
            $table->string('sale_code')->nullable();
            $table->unique(['period_id', 'reference']);
            $table->index(['period_id', 'date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vn_entries');
        Schema::dropIfExists('vn_periods');
        Schema::dropIfExists('vn_books');
    }
};
