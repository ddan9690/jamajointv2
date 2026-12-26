<?php

namespace App\Jobs;

use App\Models\ExamResultSnapshot;
use App\Services\ExamResultSnapshotService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class BuildExamResultSnapshotJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;
    public int $timeout = 300;

    public function __construct(
        public int $examId,
        public ?int $snapshotId = null,
        public string $triggerReason = 'queued',
    ) {
    }

    public function handle(ExamResultSnapshotService $snapshotService): void
    {
        if ($this->snapshotId !== null) {
            $target = ExamResultSnapshot::where('exam_id', $this->examId)
                ->whereKey($this->snapshotId)
                ->first(['id', 'version', 'status']);

            if (! $target || $target->status === ExamResultSnapshot::STATUS_READY) {
                return;
            }

            $newerExists = ExamResultSnapshot::where('exam_id', $this->examId)
                ->where('version', '>', $target->version)
                ->whereIn('status', [
                    ExamResultSnapshot::STATUS_PENDING,
                    ExamResultSnapshot::STATUS_PROCESSING,
                    ExamResultSnapshot::STATUS_READY,
                ])
                ->exists();

            if ($newerExists) {
                $target->update([
                    'status' => ExamResultSnapshot::STATUS_FAILED,
                    'is_current' => false,
                    'error_message' => 'Superseded by a newer snapshot version.',
                ]);

                return;
            }
        }

        $snapshotService->build($this->examId, $this->snapshotId, $this->triggerReason);
    }
}
