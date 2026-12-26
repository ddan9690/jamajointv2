<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ExamResultSnapshotStudent extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'snapshot_id',
        'exam_id',
        'row_num',
        'position',
        'student_id',
        'school_id',
        'admission_number',
        'student_name',
        'school_name',
        'school_slug',
        'stream_name',
        'gender',
        'paper_scores',
        'raw_avg',
        'avg',
        'grade',
        'points',
    ];

    protected function casts(): array
    {
        return [
            'row_num' => 'integer',
            'position' => 'integer',
            'student_id' => 'integer',
            'school_id' => 'integer',
            'paper_scores' => 'array',
            'raw_avg' => 'float',
            'avg' => 'integer',
            'points' => 'integer',
        ];
    }

    public function snapshot(): BelongsTo
    {
        return $this->belongsTo(ExamResultSnapshot::class, 'snapshot_id');
    }

    public function exam(): BelongsTo
    {
        return $this->belongsTo(Exam::class);
    }
}
