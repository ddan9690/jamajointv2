<?php

namespace App\Services\Pdf;

use App\Models\Exam;
use App\Models\ExamResultSnapshot;
use App\Services\ExamResultSnapshotService;
use Illuminate\Support\Facades\DB;

class PdfReportDataService
{
    public function __construct(
        protected ExamResultSnapshotService $snapshotService,
    ) {
    }

    public function getActiveSnapshotMeta(Exam $exam): ExamResultSnapshot
    {
        return $this->snapshotService->getActiveSnapshotMeta($exam);
    }

    public function getSchoolRanking(Exam $exam, ExamResultSnapshot $snapshot): array
    {
        $fullSnapshot = ExamResultSnapshot::where('exam_id', $exam->id)
            ->whereKey($snapshot->id)
            ->first() ?? $snapshot;

        $ranking = $this->snapshotService->getSchoolRankingPayload($exam, $fullSnapshot);

        // Choose orientation based on actual dynamic grade column count
        $gradeCount = count($ranking['grades'] ?? []);
        $ranking['recommended_orientation'] = $gradeCount > 8 ? 'landscape' : 'portrait';

        return $ranking;
    }

    public function getMySchoolMeta(Exam $exam, int $schoolId, ExamResultSnapshot $snapshot): array
    {
        $payload = $this->snapshotService->getMySchoolResultsPayload(
            exam: $exam,
            schoolId: $schoolId,
            snapshot: $snapshot,
            page: 1,
            perPage: 25,
        );

        return [
            'version' => $payload['version'],
            'computed_at_human' => $payload['computed_at_human'],
            'overview' => $payload['overview'],
            'papers' => $payload['papers'],
            'stream_analysis' => $payload['stream_analysis'],
        ];
    }

    public function getTopStudents(Exam $exam, ExamResultSnapshot $snapshot): array
    {
        return $this->snapshotService->getTopStudentsPayload($exam, $snapshot);
    }

    /**
     * Stream a school's complete Merit List in memory-safe indexed chunks.
     * Reuses global competition position, raw paper scores, rounded avg, and grade.
     *
     * @param  callable(array<int, array<string, mixed>>, int, int): void  $callback
     */
    public function chunkMySchoolMeritList(
        int $snapshotId,
        int $schoolId,
        int $chunkSize,
        callable $callback,
    ): void {
        $total = (int) DB::table('exam_result_snapshot_students')
            ->where('snapshot_id', $snapshotId)
            ->where('school_id', $schoolId)
            ->count();

        if ($total === 0) {
            return;
        }

        $offset = 0;
        $chunkIndex = 0;
        $totalChunks = (int) ceil($total / $chunkSize);

        while ($offset < $total) {
            $chunkIndex++;
            $records = DB::table('exam_result_snapshot_students')
                ->where('snapshot_id', $snapshotId)
                ->where('school_id', $schoolId)
                ->orderBy('row_num')
                ->offset($offset)
                ->limit($chunkSize)
                ->get([
                    'position',
                    'admission_number',
                    'student_name',
                    'stream_name',
                    'gender',
                    'paper_scores',
                    'avg',
                    'grade',
                ]);

            if ($records->isEmpty()) {
                break;
            }

            $rows = [];
            foreach ($records as $idx => $record) {
                $scores = is_string($record->paper_scores)
                    ? json_decode($record->paper_scores, true)
                    : (is_array($record->paper_scores) ? $record->paper_scores : []);

                $rows[] = [
                    'row_num' => $offset + $idx + 1,
                    'position' => (int) $record->position,
                    'adm' => (string) $record->admission_number,
                    'name' => (string) $record->student_name,
                    'stream' => (string) ($record->stream_name ?? ''),
                    'gender' => (string) ($record->gender ?? ''),
                    'paper_scores' => is_array($scores) ? $scores : [],
                    'avg' => (int) $record->avg,
                    'grade' => $record->grade,
                ];
            }

            $callback($rows, $chunkIndex, $totalChunks);
            $offset += $records->count();
            unset($records, $rows);
        }
    }

    /**
     * Stream ALL eligible students globally using O(log N) indexed row_num ranges
     * (never uses deep OFFSET scans; handles 10,000–20,000+ students with flat memory).
     *
     * @param  callable(array<int, array<string, mixed>>, int, int): void  $callback
     */
    public function chunkOverallStudents(
        int $snapshotId,
        int $totalEligible,
        int $chunkSize,
        callable $callback,
    ): void {
        if ($totalEligible <= 0) {
            return;
        }

        $totalChunks = (int) ceil($totalEligible / $chunkSize);

        for ($chunkIndex = 1; $chunkIndex <= $totalChunks; $chunkIndex++) {
            $fromRow = (($chunkIndex - 1) * $chunkSize) + 1;
            $toRow = min($totalEligible, $chunkIndex * $chunkSize);

            $records = DB::table('exam_result_snapshot_students')
                ->where('snapshot_id', $snapshotId)
                ->whereBetween('row_num', [$fromRow, $toRow])
                ->orderBy('row_num')
                ->get([
                    'row_num',
                    'position',
                    'admission_number',
                    'student_name',
                    'school_name',
                    'stream_name',
                    'gender',
                    'paper_scores',
                    'avg',
                    'grade',
                ]);

            if ($records->isEmpty()) {
                continue;
            }

            $rows = [];
            foreach ($records as $record) {
                $scores = is_string($record->paper_scores)
                    ? json_decode($record->paper_scores, true)
                    : (is_array($record->paper_scores) ? $record->paper_scores : []);

                $rows[] = [
                    'row_num' => (int) $record->row_num,
                    'position' => (int) $record->position,
                    'adm' => (string) $record->admission_number,
                    'name' => (string) $record->student_name,
                    'school' => (string) $record->school_name,
                    'stream' => (string) ($record->stream_name ?? ''),
                    'gender' => (string) ($record->gender ?? ''),
                    'paper_scores' => is_array($scores) ? $scores : [],
                    'avg' => (int) $record->avg,
                    'grade' => $record->grade,
                ];
            }

            $callback($rows, $chunkIndex, $totalChunks);
            unset($records, $rows);
        }
    }

    /**
     * Ordered dynamic examination papers directly from the snapshot metadata.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getOrderedPapers(ExamResultSnapshot $snapshot): array
    {
        $papers = [];
        $rawPapers = is_array($snapshot->paper_performance) ? $snapshot->paper_performance : [];

        foreach ($rawPapers as $paper) {
            $papers[] = [
                'id' => (int) ($paper['id'] ?? 0),
                'name' => (string) ($paper['name'] ?? ''),
                'code' => $paper['code'] ?? null,
                'position' => (int) ($paper['position'] ?? 0),
                'out_of' => (int) ($paper['out_of'] ?? 100),
            ];
        }

        usort($papers, static fn (array $a, array $b) => $a['position'] <=> $b['position'] ?: $a['id'] <=> $b['id']);

        return $papers;
    }
}
