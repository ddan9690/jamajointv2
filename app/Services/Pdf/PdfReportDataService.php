<?php

namespace App\Services\Pdf;

use App\Models\Exam;
use App\Services\ExamResultService;

/**
 * Live, snapshot-free data source for PDF reports.
 * Delegates directly to ExamResultService::compute() so all school means,
 * paper means, stream means, student averages, and positions tally 100%
 * with the browser views while reflecting current live database marks.
 */
class PdfReportDataService
{
    public const TOP_OVERALL_LIMIT = 50;
    public const TOP_GENDER_LIMIT = 20;

    public function __construct(
        protected ExamResultService $resultService,
    ) {
    }

    /**
     * Compute live examination data matching the browser's exact methodology
     * without reading or writing snapshots.
     */
    public function computeLiveExamData(Exam $exam, ?int $onlySchoolId = null): array
    {
        $computed = $this->resultService->compute($exam);

        $papers = array_map(static fn (array $p) => [
            'id' => (int) ($p['id'] ?? 0),
            'name' => (string) ($p['name'] ?? ''),
            'code' => $p['code'] ?? null,
            'position' => (int) ($p['position'] ?? 0),
            'out_of' => max(1, (int) ($p['out_of'] ?? 100)),
        ], $computed['paper_performance'] ?? []);

        $schoolNames = [];
        $schools = [];
        foreach ($computed['school_rankings'] ?? [] as $sRow) {
            $sid = (int) ($sRow['school_id'] ?? 0);
            $schoolNames[$sid] = (string) ($sRow['name'] ?? '');

            $schoolPapers = array_map(static fn (array $sp) => [
                'id' => (int) ($sp['id'] ?? 0),
                'name' => (string) ($sp['name'] ?? ''),
                'code' => $sp['code'] ?? null,
                'out_of' => max(1, (int) ($sp['out_of'] ?? 100)),
                'entry' => (int) ($sp['eligible_students_count'] ?? 0),
                'mean_score' => number_format((float) ($sp['mean_score'] ?? 0), 4, '.', ''),
            ], $sRow['paper_performance'] ?? []);

            $schoolStreams = array_map(static fn (array $st) => [
                'stream_id' => (int) ($st['stream_id'] ?? 0),
                'name' => (string) ($st['name'] ?? 'Stream'),
                'has_entries' => (bool) ($st['has_entries'] ?? false),
                'position' => $st['position'] ?? null,
                'entry' => (int) ($st['total_students'] ?? 0),
                'mean_points' => (float) ($st['mean_points'] ?? 0),
                'mean_score' => number_format((float) ($st['mean_score'] ?? 0), 4, '.', ''),
            ], $sRow['streams'] ?? []);

            $schools[] = [
                'school_id' => $sid,
                'name' => (string) ($sRow['name'] ?? ''),
                'slug' => (string) ($sRow['slug'] ?? ''),
                'has_entries' => (bool) ($sRow['has_entries'] ?? false),
                'position' => $sRow['position'] ?? null,
                'entry' => (int) ($sRow['total_students'] ?? 0),
                'mean_points' => (float) ($sRow['mean_points'] ?? 0),
                'mean_score' => number_format((float) ($sRow['mean_score'] ?? 0), 4, '.', ''),
                'papers' => $schoolPapers,
                'streams' => $schoolStreams,
            ];
        }

        $students = [];
        $rowNum = 0;
        foreach ($computed['student_standings'] ?? [] as $st) {
            $sid = (int) ($st['school_id'] ?? 0);
            if ($onlySchoolId !== null && $sid !== $onlySchoolId) {
                continue;
            }

            $rowNum++;
            $paperScores = [];
            if (is_array($st['papers'] ?? null)) {
                foreach ($st['papers'] as $pid => $pData) {
                    $paperScores[(int) $pid] = (int) (is_array($pData) ? ($pData['score'] ?? 0) : $pData);
                }
            }

            $students[] = [
                'id' => (int) ($st['id'] ?? 0),
                'school_id' => $sid,
                'school' => $schoolNames[$sid] ?? '',
                'stream' => (string) ($st['stream'] ?? ''),
                'adm' => (string) ($st['adm'] ?? ''),
                'name' => (string) ($st['name'] ?? ''),
                'gender' => isset($st['gender']) && $st['gender'] !== '' ? strtoupper((string) $st['gender']) : '',
                'paper_scores' => $paperScores,
                'raw_avg' => (float) ($st['raw_avg'] ?? 0),
                'avg' => (int) ($st['avg'] ?? 0),
                'row_num' => $rowNum,
                'position' => (int) ($st['pos'] ?? $rowNum),
            ];
        }

        return [
            'papers' => $papers,
            'schools' => $schools,
            'overall' => [
                'entry' => (int) ($computed['total_students_count'] ?? 0),
                'mean_score' => number_format((float) ($computed['mean_score'] ?? 0), 4, '.', ''),
            ],
            'students' => $students,
        ];
    }

    /**
     * Build Top 50 Overall, Top 20 Male, and Top 20 Female lists (with cutoff ties included)
     * from a pre-sorted live students array.
     *
     * @param  array<int, array<string, mixed>>  $sortedStudents
     */
    public function extractTopStudents(array $sortedStudents, array $papers): array
    {
        return [
            'papers' => $papers,
            'limits' => [
                'overall' => self::TOP_OVERALL_LIMIT,
                'male' => self::TOP_GENDER_LIMIT,
                'female' => self::TOP_GENDER_LIMIT,
            ],
            'overall' => $this->sliceTopWithTies($sortedStudents, self::TOP_OVERALL_LIMIT, null),
            'male' => $this->sliceTopWithTies($sortedStudents, self::TOP_GENDER_LIMIT, 'M'),
            'female' => $this->sliceTopWithTies($sortedStudents, self::TOP_GENDER_LIMIT, 'F'),
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $sortedStudents
     * @return array<int, array<string, mixed>>
     */
    private function sliceTopWithTies(array $sortedStudents, int $limit, ?string $gender): array
    {
        $pool = [];
        foreach ($sortedStudents as $student) {
            if ($gender !== null && strtoupper((string) ($student['gender'] ?? '')) !== $gender) {
                continue;
            }
            $pool[] = $student;
        }

        if (empty($pool)) {
            return [];
        }

        $result = [];
        $cutoffRawAvg = null;
        $prevRawAvg = null;
        $rank = 0;

        foreach ($pool as $index => $row) {
            $rawAvg = (float) $row['raw_avg'];
            if ($prevRawAvg === null || abs($rawAvg - $prevRawAvg) > 1e-9) {
                $rank = $index + 1;
                $prevRawAvg = $rawAvg;
            }

            if ($index < $limit) {
                $cutoffRawAvg = $rawAvg;
            } elseif ($cutoffRawAvg === null || abs($rawAvg - $cutoffRawAvg) > 1e-9) {
                break;
            }

            $row['row_num'] = $index + 1;
            $row['position'] = $gender === null ? (int) $row['position'] : $rank;
            $result[] = $row;
        }

        return $result;
    }
}
