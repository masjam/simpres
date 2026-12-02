<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('attendance_schedules', function (Blueprint $table) {
            $table->id();
            $table->unsignedTinyInteger('day_of_week');
            $table->unsignedTinyInteger('grade_level');
            $table->time('check_in_start');
            $table->time('on_time_until');
            $table->unsignedSmallInteger('late_tolerance_minutes')->default(0);
            $table->time('check_out_start');
            $table->time('check_out_end');
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['day_of_week', 'grade_level']);
        });

        Schema::create('special_schedules', function (Blueprint $table) {
            $table->id();
            $table->date('date')->index();
            $table->unsignedTinyInteger('grade_level')->nullable();
            $table->string('name', 120);
            $table->time('check_in_start');
            $table->time('on_time_until');
            $table->unsignedSmallInteger('late_tolerance_minutes')->default(0);
            $table->time('check_out_start');
            $table->time('check_out_end');
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['date', 'grade_level']);
        });

        Schema::create('holidays', function (Blueprint $table) {
            $table->id();
            $table->date('date')->index();
            $table->string('name', 120);
            $table->unsignedTinyInteger('grade_level')->nullable();
            $table->string('notes')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('holidays');
        Schema::dropIfExists('special_schedules');
        Schema::dropIfExists('attendance_schedules');
    }
};
