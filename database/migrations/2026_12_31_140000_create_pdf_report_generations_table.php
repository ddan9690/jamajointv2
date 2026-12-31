<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pdf_report_generations', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignId('exam_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('school_id')->nullable();
            $table->unsignedInteger('snapshot_version');
            $table->string('report_type', 40); // school_ranking | my_school | overall_students | top_students | all_reports
            $table->string('status', 20)->default('pending'); // pending | processing | completed | failed
            $table->unsignedTinyInteger('progress')->default(0);
            $table->string('stage', 160)->nullable();

            $table->string('file_path', 500)->nullable();
            $table->string('file_name', 255)->nullable();
            $table->unsignedBigInteger('file_size')->nullable();
            $table->unsignedInteger('page_count')->nullable();
            $table->text('error_message')->nullable();

            $table->string('download_token', 64)->unique();
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->index(
                ['exam_id', 'user_id', 'report_type', 'school_id', 'snapshot_version', 'status'],
                'prg_lookup_idx'
            );
            $table->index(['status', 'expires_at'], 'prg_expiry_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pdf_report_generations');
    }
};
