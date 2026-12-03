<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('coaching_types', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('coaching_rules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('coaching_type_id')->constrained()->cascadeOnDelete();
            $table->string('trigger_type', 30);
            $table->unsignedSmallInteger('threshold_count')->default(1);
            $table->unsignedSmallInteger('period_days')->default(1);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('coachings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->foreignId('attendance_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('coaching_type_id')->constrained()->cascadeOnDelete();
            $table->date('scheduled_date')->index();
            $table->string('status', 20)->index();
            $table->text('notes')->nullable();
            $table->foreignId('handled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->unique(['attendance_id', 'coaching_type_id']);
        });

        Schema::create('counseling_notes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->foreignId('coaching_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('counselor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('note');
            $table->timestamp('followed_up_at');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('counseling_notes');
        Schema::dropIfExists('coachings');
        Schema::dropIfExists('coaching_rules');
        Schema::dropIfExists('coaching_types');
    }
};
