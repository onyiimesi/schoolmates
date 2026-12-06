<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        if (! Schema::hasTable('assignment_results')) {
            Schema::create('assignment_results', function (Blueprint $table) {
                $table->id();
                $table->string('sch_id');
                $table->string('campus');
                $table->string('period');
                $table->string('term');
                $table->string('session');
                $table->unsignedBigInteger('assignment_id');
                $table->string('student_id');
                $table->string('subject_id');
                $table->string('question_type');
                $table->string('student_mark');
                $table->string('total_mark');
                $table->string('score');

                $table->foreign('assignment_id')->references('id')->on('assignments')->onDelete('cascade');
                $table->timestamps();
            });
        } elseif (Schema::hasTable('assignments')) {
            // The earlier assignment_results migration predates the assignments
            // table. Ensure the foreign key exists on fresh installations while
            // remaining safe for databases that already have it.
            try {
                Schema::table('assignment_results', function (Blueprint $table) {
                    $table->foreign('assignment_id')->references('id')->on('assignments')->onDelete('cascade');
                });
            } catch (Throwable) {
                // Foreign key already exists.
            }
        }
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('assignment_results');
    }
};
