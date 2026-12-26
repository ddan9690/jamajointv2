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
        Schema::create('exam_result_snapshot_students', function (Blueprint $table) {
            $table->id();
            $table->foreignId('snapshot_id')
                ->constrained('exam_result_snapshots')
                ->cascadeOnDelete();
            $table->foreignId('exam_id')
                ->constrained('exams')
                ->cascadeOnDelete();

            // 1..N global sequential ordering for O(log N) range pagination without deep OFFSET scans
            $table->unsignedInteger('row_num');
            // Standard competition rank across all participating schools (1, 2, 2, 4, ...)
            $table->unsignedInteger('position');

            $table->unsignedBigInteger('student_id');
            $table->unsignedBigInteger('school_id');
            $table->string('admission_number', 100);
            $table->string('student_name', 255);
            $table->string('school_name', 255);
            $table->string('school_slug', 255)->nullable();
            $table->string('stream_name', 150)->nullable();
            $table->string('gender', 16)->nullable();

            // Compact raw paper marks map: { "<exam_paper_id>": <int raw_score> }
            $table->json('paper_scores');
            $table->decimal('raw_avg', 10, 6);
            $table->unsignedSmallInteger('avg');
            $table->string('grade', 16)->nullable();
            $table->unsignedSmallInteger('points')->default(0);

            $table->unique(['snapshot_id', 'student_id'], 'erss_snapshot_student_unique');
            $table->unique(['snapshot_id', 'row_num'], 'erss_snapshot_rownum_unique');
            $table->index(['exam_id', 'snapshot_id', 'position'], 'erss_exam_snapshot_pos_idx');
            $table->index(['snapshot_id', 'school_id', 'row_num'], 'erss_snapshot_school_rownum_idx');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('exam_result_snapshot_students');
    }
};
