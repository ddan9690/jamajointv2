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
        Schema::table('exam_result_snapshot_students', function (Blueprint $table) {
            // Supports O(log N + K) Top-N Male / Female index scans ordered by global row_num
            $table->index(['snapshot_id', 'gender', 'row_num'], 'erss_snapshot_gender_rownum_idx');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('exam_result_snapshot_students', function (Blueprint $table) {
            $table->dropIndex('erss_snapshot_gender_rownum_idx');
        });
    }
};
