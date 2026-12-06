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
        if (! Schema::hasTable('academic_calenders')) {
            Schema::create('academic_calenders', function (Blueprint $table) {
                $table->id();
                $table->string('sch_id');
                $table->string('period');
                $table->string('term');
                $table->string('session');
                $table->string('title');
                $table->string('description');
                $table->string('file');
                $table->timestamps();
            });
        }
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('academic_calenders');
    }
};
