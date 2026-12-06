<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('general_expense_funds')) {
            Schema::create('general_expense_funds', function (Blueprint $table) {
                $table->id();
                $table->string('sch_id')->index();
                $table->string('period')->nullable();
                $table->string('term')->nullable();
                $table->string('session')->nullable();
                $table->string('bank_name')->nullable();
                $table->string('account_name')->nullable();
                $table->string('reference')->nullable();
                $table->string('description')->nullable();
                $table->decimal('amount', 15, 2)->default(0);
                $table->string('received_date')->nullable();
                $table->unsignedBigInteger('created_by')->nullable();
                $table->timestamps();

                $table->index(['sch_id', 'term', 'session']);
            });
        }

        if (! Schema::hasTable('general_expense_allocations')) {
            Schema::create('general_expense_allocations', function (Blueprint $table) {
                $table->id();
                $table->string('sch_id')->index();
                $table->unsignedBigInteger('general_expense_fund_id')->nullable()->index();
                $table->string('campus')->index();
                $table->string('period')->nullable();
                $table->string('term')->nullable();
                $table->string('session')->nullable();
                $table->decimal('amount', 15, 2)->default(0);
                $table->string('memo')->nullable();
                $table->unsignedBigInteger('allocated_by')->nullable();
                $table->string('allocated_at')->nullable();
                $table->timestamps();

                $table->index(['sch_id', 'campus']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('general_expense_allocations');
        Schema::dropIfExists('general_expense_funds');
    }
};
