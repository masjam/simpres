<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tap_logs', function (Blueprint $table) {
            $table->id();
            $table->char('uuid', 36)->unique();
            $table->foreignId('student_id')->nullable()->constrained()->nullOnDelete();
            $table->string('uid', 20)->index();
            $table->timestamp('tapped_at')->index();
            $table->timestamp('received_at')->nullable();
            $table->integer('clock_offset_seconds')->nullable();
            $table->boolean('is_suspicious_time')->default(false)->index();
            $table->foreignId('kiosk_device_id')->nullable()->constrained()->nullOnDelete();
            $table->string('photo_path')->nullable();
            $table->string('result', 30)->index();
            $table->timestamps();

            $table->index(['student_id', 'tapped_at']);
        });

        Schema::create('attendances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->foreignId('classroom_id')->constrained()->cascadeOnDelete();
            $table->date('date')->index();
            $table->string('status', 20)->index();
            $table->timestamp('check_in_at')->nullable();
            $table->timestamp('check_out_at')->nullable();
            $table->unsignedSmallInteger('late_minutes')->default(0);
            $table->string('late_reason_type', 30)->nullable();
            $table->text('late_reason_note')->nullable();
            $table->boolean('late_excused')->default(false);
            $table->foreignId('late_excused_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('late_excused_at')->nullable();
            $table->text('late_excused_reason')->nullable();
            $table->boolean('not_checked_out')->default(false);
            $table->boolean('not_checked_in')->default(false);
            $table->string('not_checked_in_status', 20)->nullable();
            $table->foreignId('not_checked_in_confirmed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('not_checked_in_confirmed_at')->nullable();
            $table->boolean('early_leave')->default(false);
            $table->string('early_leave_status', 20)->nullable();
            $table->foreignId('early_leave_confirmed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('early_leave_confirmed_at')->nullable();
            $table->text('early_leave_note')->nullable();
            $table->boolean('counts_toward_attendance')->default(true);
            $table->boolean('is_status_locked')->default(false);
            $table->boolean('is_check_in_locked')->default(false);
            $table->boolean('is_check_out_locked')->default(false);
            $table->string('check_in_photo_path')->nullable();
            $table->string('check_out_photo_path')->nullable();
            $table->string('source', 20)->default('kiosk');
            $table->text('notes')->nullable();
            $table->string('attachment_path')->nullable();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['student_id', 'date']);
            $table->index(['classroom_id', 'date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('attendances');
        Schema::dropIfExists('tap_logs');
    }
};
