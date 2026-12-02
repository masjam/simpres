<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('students', function (Blueprint $table) {
            $table->id();
            $table->string('nis', 30)->unique();
            $table->string('nisn', 30)->nullable();
            $table->string('name');
            $table->string('nickname', 100)->nullable();
            $table->string('pronunciation_name', 150)->nullable();
            $table->date('birth_date');
            $table->string('gender', 1);
            $table->string('photo_path')->nullable();
            $table->string('activation_code_hash')->nullable();
            $table->timestamp('activation_code_expires_at')->nullable();
            $table->string('status', 20)->default('active')->index();
            $table->timestamps();

            $table->index('name');
        });

        Schema::create('student_enrollments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->foreignId('classroom_id')->constrained()->cascadeOnDelete();
            $table->foreignId('academic_year_id')->constrained()->cascadeOnDelete();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['student_id', 'academic_year_id']);
            $table->index(['classroom_id', 'is_active']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('student_enrollments');
        Schema::dropIfExists('students');
    }
};
