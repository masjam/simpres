<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('school_settings', function (Blueprint $table) {
            $table->id();
            $table->string('school_name', 150)->default('SD Negeri Contoh');
            $table->string('school_address')->nullable();
            $table->string('school_phone', 50)->nullable();
            $table->string('principal_name', 150)->nullable();
            $table->string('principal_nip', 50)->nullable();
            $table->string('pdf_paper_size', 10)->default('a4');
            $table->unsignedSmallInteger('photo_retention_days')->default(90);
            $table->unsignedSmallInteger('pickup_open_minutes_before_dismissal')->default(30);
            $table->unsignedSmallInteger('pickup_cooldown_minutes')->default(15);
            $table->timestamps();
        });

        Schema::create('report_exports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('type', 30);
            $table->string('format', 10);
            $table->string('paper_size', 10)->nullable();
            $table->json('filters');
            $table->string('status', 20)->index();
            $table->string('file_path')->nullable();
            $table->string('file_name')->nullable();
            $table->text('error_message')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('report_exports');
        Schema::dropIfExists('school_settings');
    }
};
