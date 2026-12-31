<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PdfReportGeneration extends Model
{
    use HasUuids;

    public const TYPE_SCHOOL_RANKING = 'school_ranking';
    public const TYPE_MY_SCHOOL = 'my_school';
    public const TYPE_OVERALL_STUDENTS = 'overall_students';
    public const TYPE_TOP_STUDENTS = 'top_students';
    public const TYPE_ALL_REPORTS = 'all_reports';

    public const STATUS_PENDING = 'pending';
    public const STATUS_PROCESSING = 'processing';
    public const STATUS_COMPLETED = 'completed';
    public const STATUS_FAILED = 'failed';

    public const VALID_TYPES = [
        self::TYPE_SCHOOL_RANKING,
        self::TYPE_MY_SCHOOL,
        self::TYPE_OVERALL_STUDENTS,
        self::TYPE_TOP_STUDENTS,
        self::TYPE_ALL_REPORTS,
    ];

    protected $keyType = 'string';

    public $incrementing = false;

    protected $fillable = [
        'exam_id',
        'user_id',
        'school_id',
        'snapshot_version',
        'report_type',
        'status',
        'progress',
        'stage',
        'file_path',
        'file_name',
        'file_size',
        'page_count',
        'error_message',
        'download_token',
        'expires_at',
        'completed_at',
    ];

    protected function casts(): array
    {
        return [
            'school_id' => 'integer',
            'snapshot_version' => 'integer',
            'progress' => 'integer',
            'file_size' => 'integer',
            'page_count' => 'integer',
            'expires_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    public function exam(): BelongsTo
    {
        return $this->belongsTo(Exam::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function school(): BelongsTo
    {
        return $this->belongsTo(School::class);
    }

    public function isExpired(): bool
    {
        return $this->expires_at !== null && $this->expires_at->isPast();
    }

    public function isCompletedAndValid(): bool
    {
        return $this->status === self::STATUS_COMPLETED
            && ! $this->isExpired()
            && is_string($this->file_path)
            && $this->file_path !== '';
    }
}
