<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['invoices', 'expenses', 'payments'] as $table) {
            if (! Schema::hasTable($table) || Schema::hasColumn($table, 'chart_account_id')) {
                continue;
            }

            Schema::table($table, function (Blueprint $blueprint) {
                $blueprint->unsignedBigInteger('chart_account_id')->nullable()->index();
            });
        }
    }

    public function down(): void
    {
        foreach (['invoices', 'expenses', 'payments'] as $table) {
            if (! Schema::hasTable($table) || ! Schema::hasColumn($table, 'chart_account_id')) {
                continue;
            }

            Schema::table($table, function (Blueprint $blueprint) {
                $blueprint->dropColumn('chart_account_id');
            });
        }
    }
};
