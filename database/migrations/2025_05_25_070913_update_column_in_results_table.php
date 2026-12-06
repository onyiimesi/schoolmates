<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('results', function (Blueprint $table) {
            if (Schema::hasColumn('results', 'result_type')) {
                $table->string('result_type')->change()->nullable()->comment('Type of result, e.g., midterm, end term');
            } else {
                $table->string('result_type')->nullable()->comment('Type of result, e.g., midterm, end term');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (! Schema::hasColumn('results', 'result_type')) {
            return;
        }

        Schema::table('results', function (Blueprint $table) {
            $table->string('result_type')->change()->nullable(false)->comment('Type of result, e.g., midterm, end term');
        });
    }
};
