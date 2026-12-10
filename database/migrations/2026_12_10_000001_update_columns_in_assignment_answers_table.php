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
        Schema::table('assignment_answers', function (Blueprint $table) {
            $table->longText('question')->change();
            $table->longText('answer')->change();
            $table->longText('correct_answer')->change();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('assignment_answers', function (Blueprint $table) {
            $table->string('question')->change();
            $table->string('answer')->change();
            $table->string('correct_answer')->change();
        });
    }
};
