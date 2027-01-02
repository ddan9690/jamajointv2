<?php

namespace App\Services;

use App\Models\Exam;
use App\Models\ExamResultSnapshot;
use App\Models\ExamResultSnapshotStudent;
use App\Models\Grading;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class ExamResultSnapshotService
{
    public const OVERALL_RANKING_PER_PAGE = 100;

    public const TOP_OVERALL_LIMIT = 50;

    public const TOP_GENDER_LIMIT = 20;

    private const CACHE_TTL_HOURS = 24;

    private const SNAPSHOT_BUILD_LOCK_SECONDS = 300;

    private const SNAPSHOT_META_COLUMNS = [
        'id',
        'exam_id',
        'version',
        'status',
        'is_current',
        'trigger_reason',
        'participating_schools_count',
        'total_students_count',
        'male_students_count',
        'female_students_count',
        'mean_score',
        'mean_grade',
        'pass_percentage',
        'paper_performance',
        'error_message',
        'computed_at',
    ];

    public function __construct(
        protected ExamResultService $resultService,
    ) {
    }

    public function cacheKey(int $examId): string
    {
        return "exam:{$examId}:result_snapshot:current";
    }

    public function schoolRankingCacheKey(Exam $exam, int $version): string
    {
        return "exam:{$exam->id}:year:{$exam->academic_year_id}:form:{$exam->form_id}:v{$version}:school_ranking";
    }

    public function schoolPerformanceCacheKey(Exam $exam, int $schoolId, int $version): string
    {
        return "exam:{$exam->id}:year:{$exam->academic_year_id}:form:{$exam->form_id}:school:{$schoolId}:v{$version}:performance";
    }

    public function studentRankingMetaCacheKey(Exam $exam, int $version): string
    {
        return "exam:{$exam->id}:year:{$exam->academic_year_id}:form:{$exam->form_id}:v{$version}:student_ranking:meta";
    }

    public function studentRankingPageCacheKey(Exam $exam, int $version, int $page): string
    {
        return "exam:{$exam->id}:year:{$exam->academic_year_id}:form:{$exam->form_id}:v{$version}:student_ranking:page:{$page}";
    }

    public function topStudentsCacheKey(Exam $exam, int $version): string
    {
        return "exam:{$exam->id}:year:{$exam->academic_year_id}:form:{$exam->form_id}:v{$version}:top_students";
    }

    public function mySchoolMetaCacheKey(Exam $exam, int $schoolId, int $version): string
    {
        return "exam:{$exam->id}:year:{$exam->academic_year_id}:form:{$exam->form_id}:school:{$schoolId}:v{$version}:my_school_meta";
    }

    public function mySchoolPageCacheKey(Exam $exam, int $schoolId, int $version, int $perPage, int $page): string
    {
        return "exam:{$exam->id}:year:{$exam->academic_year_id}:form:{$exam->form_id}:school:{$schoolId}:v{$version}:my_school_page:{$perPage}:{$page}";
    }

    private function schoolRankingPointerKey(int $examId): string
    {
        return "exam:{$examId}:school_ranking:active_key";
    }

    private function schoolPerformancePointerKey(int $examId): string
    {
        return "exam:{$examId}:school_performance:active_keys";
    }

    private function studentRankingPointerKey(int $examId): string
    {
        return "exam:{$examId}:student_ranking:active_keys";
    }

    private function topStudentsPointerKey(int $examId): string
    {
        return "exam:{$examId}:top_students:active_key";
    }

    private function mySchoolResultsPointerKey(int $examId): string
    {
        return "exam:{$examId}:my_school_results:active_keys";
    }

    private function cacheStoreName(): string
    {
        $default = (string) config('cache.default', 'redis');

        return $default !== '' ? $default : 'redis';
    }

    public function forgetCache(int $examId): void
    {
        try {
            $store = Cache::store($this->cacheStoreName());
            $store->forget($this->cacheKey($examId));

            $activeRankingKey = $store->get($this->schoolRankingPointerKey($examId));
            if (is_string($activeRankingKey) && $activeRankingKey !== '') {
                $store->forget($activeRankingKey);
            }
            $store->forget($this->schoolRankingPointerKey($examId));

            $activeSchoolKeys = $store->get($this->schoolPerformancePointerKey($examId));
            if (is_array($activeSchoolKeys)) {
                foreach ($activeSchoolKeys as $schoolKey) {
                    if (is_string($schoolKey) && $schoolKey !== '') {
                        $store->forget($schoolKey);
                    }
                }
            }
            $store->forget($this->schoolPerformancePointerKey($examId));

            $activeStudentKeys = $store->get($this->studentRankingPointerKey($examId));
            if (is_array($activeStudentKeys)) {
                foreach ($activeStudentKeys as $studentKey) {
                    if (is_string($studentKey) && $studentKey !== '') {
                        $store->forget($studentKey);
                    }
                }
            }
            $store->forget($this->studentRankingPointerKey($examId));

            $activeTopStudentsKey = $store->get($this->topStudentsPointerKey($examId));
            if (is_string($activeTopStudentsKey) && $activeTopStudentsKey !== '') {
                $store->forget($activeTopStudentsKey);
            }
            $store->forget($this->topStudentsPointerKey($examId));

            $activeMySchoolKeys = $store->get($this->mySchoolResultsPointerKey($examId));
            if (is_array($activeMySchoolKeys)) {
                foreach ($activeMySchoolKeys as $mySchoolKey) {
                    if (is_string($mySchoolKey) && $mySchoolKey !== '') {
                        $store->forget($mySchoolKey);
                    }
                }
            }
            $store->forget($this->mySchoolResultsPointerKey($examId));
        } catch (Throwable $e) {
            Log::warning("Cache forget failed for exam {$examId}: {$e->getMessage()}");
        }
    }

    /**
     * Fetch the active ready snapshot from cache (falling back to DB or on-demand build).
     */
    public function getActiveSnapshot(Exam $exam): ExamResultSnapshot
    {
        $key = $this->cacheKey($exam->id);

        try {
            $cached = Cache::store($this->cacheStoreName())->get($key);
            if ($cached instanceof ExamResultSnapshot && $cached->is_current && $cached->status === ExamResultSnapshot::STATUS_READY) {
                return $cached;
            }
        } catch (Throwable $e) {
            Log::warning("Cache read failed for exam {$exam->id}: {$e->getMessage()}");
        }

        $current = ExamResultSnapshot::where('exam_id', $exam->id)
            ->where('is_current', true)
            ->where('status', ExamResultSnapshot::STATUS_READY)
            ->latest('version')
            ->first();

        if ($current) {
            $this->putCache($current);
            return $current;
        }

        $pending = ExamResultSnapshot::where('exam_id', $exam->id)
            ->where('status', ExamResultSnapshot::STATUS_PENDING)
            ->latest('version')
            ->first();

        $built = $this->build($exam->id, $pending?->id, $pending?->trigger_reason ?? 'on_demand');

        if ($built && $built->status === ExamResultSnapshot::STATUS_READY) {
            return $built;
        }

        return ExamResultSnapshot::where('exam_id', $exam->id)
            ->where('is_current', true)
            ->where('status', ExamResultSnapshot::STATUS_READY)
            ->latest('version')
            ->firstOrFail();
    }

    /**
     * Lightweight active snapshot metadata lookup (never loads school_rankings or student_standings JSON).
     */
    public function getActiveSnapshotMeta(Exam $exam): ExamResultSnapshot
    {
        $key = $this->cacheKey($exam->id);

        try {
            $cached = Cache::store($this->cacheStoreName())->get($key);
            if ($cached instanceof ExamResultSnapshot && $cached->is_current && $cached->status === ExamResultSnapshot::STATUS_READY) {
                return $cached;
            }
        } catch (Throwable $e) {
            Log::warning("Cache read failed for exam {$exam->id}: {$e->getMessage()}");
        }

        $current = ExamResultSnapshot::where('exam_id', $exam->id)
            ->where('is_current', true)
            ->where('status', ExamResultSnapshot::STATUS_READY)
            ->latest('version')
            ->select(self::SNAPSHOT_META_COLUMNS)
            ->first();

        if ($current) {
            return $current;
        }

        $pending = ExamResultSnapshot::where('exam_id', $exam->id)
            ->where('status', ExamResultSnapshot::STATUS_PENDING)
            ->latest('version')
            ->first(['id', 'trigger_reason']);

        $built = $this->build($exam->id, $pending?->id, $pending?->trigger_reason ?? 'on_demand');

        if ($built && $built->status === ExamResultSnapshot::STATUS_READY) {
            return $built;
        }

        return ExamResultSnapshot::where('exam_id', $exam->id)
            ->where('is_current', true)
            ->where('status', ExamResultSnapshot::STATUS_READY)
            ->latest('version')
            ->select(self::SNAPSHOT_META_COLUMNS)
            ->firstOrFail();
    }

    /**
     * Return compact, cached school ranking data derived directly from the active snapshot.
     * Guarantees the OVERALL row matches the Dashboard / Results Index Overall Summary.
     */
    public function getSchoolRankingPayload(Exam $exam, ?ExamResultSnapshot $snapshot = null): array
    {
        $snapshot ??= $this->getActiveSnapshot($exam);

        // Upgrade legacy snapshots built before per-school grade distributions & unrounded means were stored.
        if ($this->snapshotNeedsRankingUpgrade($exam, $snapshot)) {
            $upgraded = $this->build($exam->id, null, 'school_ranking_upgrade');
            if ($upgraded && $upgraded->status === ExamResultSnapshot::STATUS_READY) {
                $snapshot = $upgraded;
            }
        }

        $rankingKey = $this->schoolRankingCacheKey($exam, (int) $snapshot->version);

        try {
            $cached = Cache::store($this->cacheStoreName())->get($rankingKey);
            if (is_array($cached) && (int) ($cached['version'] ?? -1) === (int) $snapshot->version) {
                return $cached;
            }
        } catch (Throwable $e) {
            Log::warning("School ranking cache read failed for exam {$exam->id}: {$e->getMessage()}");
        }

        $gradings = Grading::where('grading_system_id', $exam->grading_system_id)
            ->orderByDesc('min_score')
            ->orderByDesc('points')
            ->get(['grade', 'min_score', 'max_score', 'points']);

        $gradeColumns = $this->resultService->orderedGradeLabels($gradings);
        $zeroGradeTemplate = array_fill_keys($gradeColumns, 0);

        $rawSchools = is_array($snapshot->school_rankings) ? $snapshot->school_rankings : [];

        $rankedSchools = [];
        $unrankedSchools = [];
        $overallGrades = $zeroGradeTemplate;

        foreach ($rawSchools as $row) {
            $entry = (int) ($row['total_students'] ?? 0);
            $hasEntries = $entry > 0;
            $meanPoints = isset($row['mean_points'])
                ? (float) $row['mean_points']
                : (float) ($row['mean_score'] ?? 0);

            $schoolGrades = $zeroGradeTemplate;
            if (isset($row['grades']) && is_array($row['grades'])) {
                foreach ($row['grades'] as $grade => $count) {
                    $intCount = (int) $count;
                    if (! array_key_exists($grade, $schoolGrades)) {
                        $schoolGrades[$grade] = 0;
                        $overallGrades[$grade] = $overallGrades[$grade] ?? 0;
                        $gradeColumns[] = $grade;
                    }
                    $schoolGrades[$grade] = $intCount;
                    $overallGrades[$grade] = ($overallGrades[$grade] ?? 0) + $intCount;
                }
            }

            $normalized = [
                'school_id' => (int) ($row['school_id'] ?? 0),
                'name' => (string) ($row['name'] ?? ''),
                'slug' => $row['slug'] ?? null,
                'county' => $row['county'] ?? null,
                'type' => $row['type'] ?? null,
                'has_entries' => $hasEntries,
                'entry' => $entry,
                'male_students' => (int) ($row['male_students'] ?? 0),
                'female_students' => (int) ($row['female_students'] ?? 0),
                'grades' => $schoolGrades,
                'mean_points' => $meanPoints,
                'mean_score' => number_format((float) ($row['mean_score'] ?? $meanPoints), 4, '.', ''),
                'mean_grade' => $hasEntries ? ($row['mean_grade'] ?? null) : null,
                'pass_percentage' => number_format((float) ($row['pass_percentage'] ?? 0), 2, '.', ''),
            ];

            if ($hasEntries) {
                $rankedSchools[] = $normalized;
            } else {
                $normalized['position'] = null;
                $unrankedSchools[] = $normalized;
            }
        }

        // Order strictly by unrounded mean_points descending, tie-aware competition ranking
        usort($rankedSchools, static function (array $a, array $b): int {
            return $b['mean_points'] <=> $a['mean_points']
                ?: $b['entry'] <=> $a['entry']
                ?: strcmp($a['name'], $b['name']);
        });

        $prevMeanPoints = null;
        $position = 0;
        foreach ($rankedSchools as $index => &$schoolRow) {
            if ($prevMeanPoints === null || abs($schoolRow['mean_points'] - $prevMeanPoints) > 1e-12) {
                $position = $index + 1;
                $prevMeanPoints = $schoolRow['mean_points'];
            }
            $schoolRow['position'] = $position;
        }
        unset($schoolRow);

        usort($unrankedSchools, static fn (array $a, array $b) => strcmp($a['name'], $b['name']));

        // OVERALL row uses the exact same aggregate metrics as the Results Index / Dashboard Overall Summary
        $summary = $this->toResultsPayload($snapshot);

        $payload = [
            'version' => (int) $snapshot->version,
            'status' => $snapshot->status,
            'computed_at' => $snapshot->computed_at?->toIso8601String(),
            'computed_at_human' => $snapshot->computed_at?->diffForHumans(),
            'participating_schools_count' => $summary['participating_schools_count'],
            'grades' => array_values(array_unique($gradeColumns)),
            'schools' => array_merge($rankedSchools, $unrankedSchools),
            'overall' => [
                'entry' => $summary['total_students_count'],
                'male_students' => $summary['male_students_count'],
                'female_students' => $summary['female_students_count'],
                'grades' => $overallGrades,
                'mean_score' => $summary['mean_score'],
                'mean_grade' => $summary['mean_grade'],
                'pass_percentage' => $summary['pass_percentage'],
            ],
        ];

        $this->putSchoolRankingCache($exam->id, $rankingKey, $payload);

        return $payload;
    }

    /**
     * Return cached, server-side paginated (100/page) Overall Student Ranking derived strictly
     * from the materialized exam_result_snapshot_students rows for the active snapshot version.
     *
     * Uses indexed row_num range scans (no deep OFFSET, no raw mark queries, no full-table loads).
     */
    public function getOverallStudentRankingPayload(
        Exam $exam,
        ?ExamResultSnapshot $snapshot = null,
        int $page = 1,
    ): array {
        $snapshot ??= $this->getActiveSnapshotMeta($exam);

        $metaKey = $this->studentRankingMetaCacheKey($exam, (int) $snapshot->version);
        $meta = null;

        try {
            $cachedMeta = Cache::store($this->cacheStoreName())->get($metaKey);
            if (is_array($cachedMeta) && (int) ($cachedMeta['version'] ?? -1) === (int) $snapshot->version) {
                $meta = $cachedMeta;
            }
        } catch (Throwable $e) {
            Log::warning("Student ranking meta cache read failed for exam {$exam->id}: {$e->getMessage()}");
        }

        if ($meta === null) {
            // Upgrade legacy snapshots created before materialized student ranking rows existed
            if ($this->snapshotNeedsStudentRankingsUpgrade($snapshot)) {
                $upgraded = $this->build($exam->id, null, 'student_ranking_upgrade');
                if ($upgraded && $upgraded->status === ExamResultSnapshot::STATUS_READY) {
                    $snapshot = $upgraded;
                    $metaKey = $this->studentRankingMetaCacheKey($exam, (int) $snapshot->version);
                }
            }

            $meta = $this->buildStudentRankingMeta($snapshot);
            $this->putStudentRankingCache($exam->id, $metaKey, $meta);
        }

        $perPage = self::OVERALL_RANKING_PER_PAGE;
        $totalEligible = (int) $meta['total_eligible'];
        $lastPage = max(1, (int) ceil($totalEligible / $perPage));
        $currentPage = max(1, min($page, $lastPage));
        $fromRow = $totalEligible > 0 ? (($currentPage - 1) * $perPage) + 1 : 0;
        $toRow = $totalEligible > 0 ? min($totalEligible, $currentPage * $perPage) : 0;

        $rows = [];
        if ($totalEligible > 0) {
            $pageKey = $this->studentRankingPageCacheKey($exam, (int) $meta['version'], $currentPage);
            $cachedRows = null;

            try {
                $candidate = Cache::store($this->cacheStoreName())->get($pageKey);
                if (is_array($candidate)) {
                    $cachedRows = $candidate;
                }
            } catch (Throwable $e) {
                Log::warning("Student ranking page cache read failed for exam {$exam->id} page {$currentPage}: {$e->getMessage()}");
            }

            if ($cachedRows !== null) {
                $rows = $cachedRows;
            } else {
                // O(log N) indexed range scan via unique (snapshot_id, row_num) — avoids deep OFFSET scans
                $records = DB::table('exam_result_snapshot_students')
                    ->where('snapshot_id', (int) $meta['snapshot_id'])
                    ->whereBetween('row_num', [$fromRow, $toRow])
                    ->orderBy('row_num')
                    ->get([
                        'row_num',
                        'position',
                        'student_id',
                        'school_id',
                        'admission_number',
                        'student_name',
                        'school_name',
                        'stream_name',
                        'gender',
                        'paper_scores',
                        'avg',
                        'grade',
                    ]);

                $rows = [];
                foreach ($records as $record) {
                    $decodedScores = is_string($record->paper_scores)
                        ? json_decode($record->paper_scores, true)
                        : (is_array($record->paper_scores) ? $record->paper_scores : []);

                    $rows[] = [
                        'row_num' => (int) $record->row_num,
                        'position' => (int) $record->position,
                        'student_id' => (int) $record->student_id,
                        'school_id' => (int) $record->school_id,
                        'adm' => (string) $record->admission_number,
                        'name' => (string) $record->student_name,
                        'school' => (string) $record->school_name,
                        'stream' => (string) ($record->stream_name ?? ''),
                        'gender' => $record->gender,
                        'paper_scores' => is_array($decodedScores) ? $decodedScores : [],
                        'avg' => (int) $record->avg,
                        'grade' => $record->grade,
                    ];
                }

                $this->putStudentRankingCache($exam->id, $pageKey, $rows);
            }
        }

        return [
            'version' => (int) $meta['version'],
            'computed_at' => $meta['computed_at'],
            'computed_at_human' => $meta['computed_at_human'],
            'papers' => $meta['papers'],
            'data' => $rows,
            'meta' => [
                'current_page' => $currentPage,
                'per_page' => $perPage,
                'last_page' => $lastPage,
                'total' => $totalEligible,
                'from' => $fromRow,
                'to' => $totalEligible > 0 ? ($fromRow + count($rows) - 1) : 0,
                'has_prev' => $currentPage > 1,
                'has_next' => $currentPage < $lastPage,
            ],
        ];
    }

    /**
     * Return cached Top 50 Overall, Top 20 Male, and Top 20 Female students derived directly
     * from the materialized exam_result_snapshot_students table for the active snapshot version.
     *
     * Uses indexed row_num / (gender, row_num) scans and includes all students tied at each cutoff.
     */
    public function getTopStudentsPayload(Exam $exam, ?ExamResultSnapshot $snapshot = null): array
    {
        $snapshot ??= $this->getActiveSnapshotMeta($exam);

        $cacheKey = $this->topStudentsCacheKey($exam, (int) $snapshot->version);

        try {
            $cached = Cache::store($this->cacheStoreName())->get($cacheKey);
            if (is_array($cached) && (int) ($cached['version'] ?? -1) === (int) $snapshot->version) {
                return $cached;
            }
        } catch (Throwable $e) {
            Log::warning("Top students cache read failed for exam {$exam->id}: {$e->getMessage()}");
        }

        if ($this->snapshotNeedsStudentRankingsUpgrade($snapshot)) {
            $upgraded = $this->build($exam->id, null, 'top_students_upgrade');
            if ($upgraded && $upgraded->status === ExamResultSnapshot::STATUS_READY) {
                $snapshot = $upgraded;
                $cacheKey = $this->topStudentsCacheKey($exam, (int) $snapshot->version);
            }
        }

        $meta = $this->buildStudentRankingMeta($snapshot);
        $totalEligible = (int) $meta['total_eligible'];
        $snapshotId = (int) $meta['snapshot_id'];

        $overall = $totalEligible > 0
            ? $this->fetchTopStudentsGroup($snapshotId, self::TOP_OVERALL_LIMIT, null)
            : [];
        $male = $totalEligible > 0
            ? $this->fetchTopStudentsGroup($snapshotId, self::TOP_GENDER_LIMIT, 'M')
            : [];
        $female = $totalEligible > 0
            ? $this->fetchTopStudentsGroup($snapshotId, self::TOP_GENDER_LIMIT, 'F')
            : [];

        $payload = [
            'version' => (int) $meta['version'],
            'computed_at' => $meta['computed_at'],
            'computed_at_human' => $meta['computed_at_human'],
            'papers' => $meta['papers'],
            'limits' => [
                'overall' => self::TOP_OVERALL_LIMIT,
                'male' => self::TOP_GENDER_LIMIT,
                'female' => self::TOP_GENDER_LIMIT,
            ],
            'overall' => $overall,
            'male' => $male,
            'female' => $female,
        ];

        $this->putTopStudentsCache($exam->id, $cacheKey, $payload);

        return $payload;
    }

    /**
     * Return cached school overview, dynamic paper performance, filter options, and server-side
     * searchable/filterable/sortable/paginated Student Merit List for a single participating school.
     *
     * Strictly uses the precomputed snapshot & global competition positions from
     * exam_result_snapshot_students (zero raw mark queries, zero recomputation).
     */
    public function getMySchoolResultsPayload(
        Exam $exam,
        int $schoolId,
        ?ExamResultSnapshot $snapshot = null,
        int $page = 1,
        int $perPage = 50,
        string $search = '',
        string $stream = '',
        string $gender = '',
        string $grade = '',
        string $sort = 'position',
        string $direction = 'asc',
    ): array {
        $snapshot ??= $this->getActiveSnapshotMeta($exam);

        $metaKey = $this->mySchoolMetaCacheKey($exam, $schoolId, (int) $snapshot->version);
        $meta = null;

        try {
            $cachedMeta = Cache::store($this->cacheStoreName())->get($metaKey);
            if (
                is_array($cachedMeta)
                && (int) ($cachedMeta['version'] ?? -1) === (int) $snapshot->version
                && is_array($cachedMeta['stream_analysis'] ?? null)
            ) {
                $meta = $cachedMeta;
            }
        } catch (Throwable $e) {
            Log::warning("My school meta cache read failed for exam {$exam->id}, school {$schoolId}: {$e->getMessage()}");
        }

        if ($meta === null) {
            // Load full snapshot record only on cold meta cache (excludes giant student_standings)
            $fullSnapshot = ExamResultSnapshot::where('exam_id', $exam->id)
                ->whereKey($snapshot->id)
                ->first([
                    'id',
                    'exam_id',
                    'version',
                    'status',
                    'is_current',
                    'participating_schools_count',
                    'total_students_count',
                    'paper_performance',
                    'school_rankings',
                    'computed_at',
                ]) ?? $snapshot;

            if (
                $this->snapshotNeedsRankingUpgrade($exam, $fullSnapshot)
                || $this->snapshotNeedsStudentRankingsUpgrade($fullSnapshot)
                || $this->snapshotNeedsStreamAnalysisUpgrade($schoolId, $fullSnapshot)
            ) {
                $upgraded = $this->build($exam->id, null, 'my_school_results_upgrade');
                if ($upgraded && $upgraded->status === ExamResultSnapshot::STATUS_READY) {
                    $fullSnapshot = $upgraded;
                    $metaKey = $this->mySchoolMetaCacheKey($exam, $schoolId, (int) $fullSnapshot->version);
                }
            }

            $meta = $this->buildMySchoolMeta($exam, $schoolId, $fullSnapshot);
            $this->putMySchoolResultsCache($exam->id, $metaKey, $meta);
        }

        $allowedPerPage = [25, 50, 100];
        $perPage = in_array($perPage, $allowedPerPage, true) ? $perPage : 50;

        $search = trim($search);
        $stream = trim($stream);
        $gender = strtoupper(trim($gender));
        if (! in_array($gender, ['M', 'F'], true)) {
            $gender = '';
        }
        $grade = trim($grade);

        $allowedSorts = ['position', 'adm', 'name', 'avg', 'grade'];
        $sort = in_array($sort, $allowedSorts, true) ? $sort : 'position';
        $direction = strtolower(trim($direction)) === 'desc' ? 'desc' : 'asc';

        $isDefaultUnfiltered = $search === ''
            && $stream === ''
            && $gender === ''
            && $grade === ''
            && $sort === 'position'
            && $direction === 'asc';

        $studentsPayload = null;
        $pageCacheKey = null;

        if ($isDefaultUnfiltered) {
            $pageCacheKey = $this->mySchoolPageCacheKey(
                $exam,
                $schoolId,
                (int) $meta['version'],
                $perPage,
                max(1, $page)
            );

            try {
                $cachedPage = Cache::store($this->cacheStoreName())->get($pageCacheKey);
                if (is_array($cachedPage)) {
                    $studentsPayload = $cachedPage;
                }
            } catch (Throwable $e) {
                Log::warning("My school page cache read failed for exam {$exam->id}, school {$schoolId}: {$e->getMessage()}");
            }
        }

        if ($studentsPayload === null) {
            $baseQuery = DB::table('exam_result_snapshot_students')
                ->where('snapshot_id', (int) $meta['snapshot_id'])
                ->where('school_id', $schoolId);

            if ($search !== '') {
                $escaped = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], mb_strtolower($search));
                $pattern = "%{$escaped}%";
                $baseQuery->where(function ($q) use ($pattern) {
                    $q->whereRaw('LOWER(admission_number) LIKE ?', [$pattern])
                        ->orWhereRaw('LOWER(student_name) LIKE ?', [$pattern]);
                });
            }

            if ($stream !== '') {
                $baseQuery->where('stream_name', $stream);
            }

            if ($gender !== '') {
                $baseQuery->where('gender', $gender);
            }

            if ($grade !== '') {
                $baseQuery->where('grade', $grade);
            }

            $totalFiltered = $isDefaultUnfiltered
                ? (int) $meta['overview']['entry']
                : (int) (clone $baseQuery)->count();

            $lastPage = max(1, (int) ceil($totalFiltered / $perPage));
            $currentPage = max(1, min($page, $lastPage));
            $offset = ($currentPage - 1) * $perPage;

            match ($sort) {
                'adm' => $baseQuery->orderBy('admission_number', $direction)->orderBy('row_num'),
                'name' => $baseQuery->orderBy('student_name', $direction)->orderBy('row_num'),
                'avg' => $baseQuery->orderBy('raw_avg', $direction)->orderBy('avg', $direction)->orderBy('row_num'),
                'grade' => $baseQuery->orderBy('points', $direction)->orderBy('raw_avg', $direction)->orderBy('row_num'),
                default => $baseQuery->orderBy('row_num', $direction),
            };

            $rows = [];
            if ($totalFiltered > 0) {
                $records = $baseQuery
                    ->offset($offset)
                    ->limit($perPage)
                    ->get([
                        'position',
                        'student_id',
                        'admission_number',
                        'student_name',
                        'stream_name',
                        'gender',
                        'paper_scores',
                        'avg',
                        'grade',
                    ]);

                foreach ($records as $index => $record) {
                    $decodedScores = is_string($record->paper_scores)
                        ? json_decode($record->paper_scores, true)
                        : (is_array($record->paper_scores) ? $record->paper_scores : []);

                    $rows[] = [
                        'row_num' => $offset + $index + 1,
                        'position' => (int) $record->position,
                        'student_id' => (int) $record->student_id,
                        'adm' => (string) $record->admission_number,
                        'name' => (string) $record->student_name,
                        'stream' => (string) ($record->stream_name ?? ''),
                        'gender' => $record->gender,
                        'paper_scores' => is_array($decodedScores) ? $decodedScores : [],
                        'avg' => (int) $record->avg,
                        'grade' => $record->grade,
                    ];
                }
            }

            $studentsPayload = [
                'data' => $rows,
                'meta' => [
                    'current_page' => $currentPage,
                    'per_page' => $perPage,
                    'last_page' => $lastPage,
                    'total' => $totalFiltered,
                    'total_eligible' => (int) $meta['overview']['entry'],
                    'from' => $totalFiltered > 0 ? $offset + 1 : 0,
                    'to' => $totalFiltered > 0 ? ($offset + count($rows)) : 0,
                    'has_prev' => $currentPage > 1,
                    'has_next' => $currentPage < $lastPage,
                    'search' => $search,
                    'stream' => $stream,
                    'gender' => $gender,
                    'grade' => $grade,
                    'sort' => $sort,
                    'direction' => $direction,
                ],
            ];

            if ($isDefaultUnfiltered && $pageCacheKey !== null && $page === $currentPage) {
                $this->putMySchoolResultsCache($exam->id, $pageCacheKey, $studentsPayload);
            }
        }

        return [
            'version' => (int) $meta['version'],
            'computed_at' => $meta['computed_at'],
            'computed_at_human' => $meta['computed_at_human'],
            'overview' => $meta['overview'],
            'papers' => $meta['papers'],
            'stream_analysis' => $meta['stream_analysis'] ?? ['grades' => [], 'streams' => [], 'overall' => ['entry' => 0, 'grades' => [], 'mean_score' => '0.0000', 'mean_grade' => null]],
            'filters' => $meta['filters'],
            'students' => $studentsPayload,
        ];
    }

    /**
     * Build compact school summary, paper-level metrics, and filter options directly from the
     * active snapshot (zero raw mark queries).
     */
    private function buildMySchoolMeta(Exam $exam, int $schoolId, ExamResultSnapshot $snapshot): array
    {
        $schools = is_array($snapshot->school_rankings) ? $snapshot->school_rankings : [];
        $schoolRow = null;

        foreach ($schools as $row) {
            if ((int) ($row['school_id'] ?? 0) === $schoolId) {
                $schoolRow = $row;
                break;
            }
        }

        $entry = (int) ($schoolRow['total_students'] ?? 0);
        $hasEntries = $entry > 0;

        $overview = [
            'school_id' => $schoolId,
            'position' => $hasEntries ? ($schoolRow['position'] ?? null) : null,
            'participating_schools_count' => (int) $snapshot->participating_schools_count,
            'entry' => $entry,
            'mean_score' => number_format((float) ($schoolRow['mean_score'] ?? 0), 4, '.', ''),
            'mean_grade' => $hasEntries ? ($schoolRow['mean_grade'] ?? null) : null,
            'pass_percentage' => number_format((float) ($schoolRow['pass_percentage'] ?? 0), 2, '.', ''),
        ];

        $papers = [];
        $rawPapers = is_array($schoolRow['paper_performance'] ?? null)
            ? $schoolRow['paper_performance']
            : (is_array($snapshot->paper_performance) ? $snapshot->paper_performance : []);

        foreach ($rawPapers as $paper) {
            $paperEntry = (int) ($paper['eligible_students_count'] ?? 0);
            $papers[] = [
                'id' => (int) ($paper['id'] ?? 0),
                'name' => (string) ($paper['name'] ?? ''),
                'code' => $paper['code'] ?? null,
                'position' => (int) ($paper['position'] ?? 0),
                'out_of' => (int) ($paper['out_of'] ?? 100),
                'entry' => $paperEntry,
                'mean_score' => number_format((float) ($paper['mean_score'] ?? 0), 4, '.', ''),
                'mean_grade' => $paperEntry > 0 ? ($paper['mean_grade'] ?? null) : null,
            ];
        }

        usort($papers, static fn (array $a, array $b) => $a['position'] <=> $b['position'] ?: $a['id'] <=> $b['id']);

        $streams = DB::table('exam_result_snapshot_students')
            ->where('snapshot_id', $snapshot->id)
            ->where('school_id', $schoolId)
            ->whereNotNull('stream_name')
            ->where('stream_name', '!=', '')
            ->distinct()
            ->orderBy('stream_name')
            ->pluck('stream_name')
            ->values()
            ->all();

        $gradings = Grading::where('grading_system_id', $exam->grading_system_id)
            ->orderByDesc('min_score')
            ->orderByDesc('points')
            ->get(['grade', 'min_score', 'max_score', 'points']);

        $grades = $this->resultService->orderedGradeLabels($gradings);
        $zeroGradeTemplate = array_fill_keys($grades, 0);

        $rawStreams = is_array($schoolRow['streams'] ?? null) ? $schoolRow['streams'] : [];
        $rankedStreams = [];
        $unrankedStreams = [];
        $overallGrades = $zeroGradeTemplate;

        foreach ($rawStreams as $rawStream) {
            $streamEntry = (int) ($rawStream['total_students'] ?? 0);
            $streamHasEntries = $streamEntry > 0;
            $streamMeanPoints = isset($rawStream['mean_points'])
                ? (float) $rawStream['mean_points']
                : (float) ($rawStream['mean_score'] ?? 0);

            $streamGrades = $zeroGradeTemplate;
            if (is_array($rawStream['grades'] ?? null)) {
                foreach ($rawStream['grades'] as $gradeLabel => $gradeCount) {
                    $intCount = (int) $gradeCount;
                    $streamGrades[$gradeLabel] = $intCount;
                    $overallGrades[$gradeLabel] = ($overallGrades[$gradeLabel] ?? 0) + $intCount;
                }
            }

            $normalizedStream = [
                'stream_id' => (int) ($rawStream['stream_id'] ?? 0),
                'name' => (string) ($rawStream['name'] ?? 'Stream'),
                'has_entries' => $streamHasEntries,
                'entry' => $streamEntry,
                'grades' => $streamGrades,
                'mean_points' => $streamMeanPoints,
                'mean_score' => number_format((float) ($rawStream['mean_score'] ?? $streamMeanPoints), 4, '.', ''),
                'mean_grade' => $streamHasEntries ? ($rawStream['mean_grade'] ?? null) : null,
            ];

            if ($streamHasEntries) {
                $rankedStreams[] = $normalizedStream;
            } else {
                $normalizedStream['position'] = null;
                $unrankedStreams[] = $normalizedStream;
            }
        }

        // Order strictly by full-precision mean_points descending (competition ranking, matching School Ranking)
        usort($rankedStreams, static function (array $a, array $b): int {
            return $b['mean_points'] <=> $a['mean_points']
                ?: $b['entry'] <=> $a['entry']
                ?: strcmp($a['name'], $b['name']);
        });

        $prevStreamMeanPoints = null;
        $streamRank = 0;
        foreach ($rankedStreams as $idx => &$sRow) {
            if ($prevStreamMeanPoints === null || abs($sRow['mean_points'] - $prevStreamMeanPoints) > 1e-12) {
                $streamRank = $idx + 1;
                $prevStreamMeanPoints = $sRow['mean_points'];
            }
            $sRow['position'] = $streamRank;
        }
        unset($sRow);

        usort($unrankedStreams, static fn (array $a, array $b) => strcmp($a['name'], $b['name']));

        // Fallback to school's snapshot grade counts if streams array is empty (keeps reconciliation exact)
        if (empty($rawStreams) && is_array($schoolRow['grades'] ?? null)) {
            foreach ($schoolRow['grades'] as $gradeLabel => $gradeCount) {
                $overallGrades[$gradeLabel] = (int) $gradeCount;
            }
        }

        $streamAnalysis = [
            'grades' => $grades,
            'streams' => array_merge($rankedStreams, $unrankedStreams),
            'overall' => [
                'entry' => $entry,
                'grades' => $overallGrades,
                'mean_score' => $overview['mean_score'],
                'mean_grade' => $overview['mean_grade'],
            ],
        ];

        return [
            'version' => (int) $snapshot->version,
            'snapshot_id' => (int) $snapshot->id,
            'computed_at' => $snapshot->computed_at?->toIso8601String(),
            'computed_at_human' => $snapshot->computed_at?->diffForHumans(),
            'overview' => $overview,
            'papers' => $papers,
            'stream_analysis' => $streamAnalysis,
            'filters' => [
                'streams' => $streams,
                'grades' => $grades,
                'genders' => [
                    ['value' => 'M', 'label' => 'Male'],
                    ['value' => 'F', 'label' => 'Female'],
                ],
            ],
        ];
    }

    /**
     * Fetch the top K eligible students (overall or within a gender cohort) ordered by global
     * row_num, including any additional students tied on full-precision raw_avg at the cutoff.
     */
    private function fetchTopStudentsGroup(int $snapshotId, int $limit, ?string $gender): array
    {
        $columns = [
            'position',
            'row_num',
            'student_id',
            'school_id',
            'admission_number',
            'student_name',
            'school_name',
            'stream_name',
            'gender',
            'paper_scores',
            'raw_avg',
            'avg',
            'grade',
        ];

        $baseQuery = DB::table('exam_result_snapshot_students')
            ->where('snapshot_id', $snapshotId)
            ->when($gender !== null, fn ($q) => $q->where('gender', $gender))
            ->orderBy('row_num');

        $records = (clone $baseQuery)->limit($limit)->get($columns);

        if ($records->count() === $limit) {
            $cutoff = $records->last();
            $cutoffRowNum = (int) $cutoff->row_num;
            $cutoffRawAvg = (float) $cutoff->raw_avg;
            $epsilon = 1e-7;

            $tied = (clone $baseQuery)
                ->where('row_num', '>', $cutoffRowNum)
                ->whereBetween('raw_avg', [$cutoffRawAvg - $epsilon, $cutoffRawAvg + $epsilon])
                ->get($columns);

            if ($tied->isNotEmpty()) {
                $records = $records->concat($tied);
            }
        }

        $rows = [];
        $prevRawAvg = null;
        $rank = 0;

        foreach ($records as $index => $record) {
            $rawAvg = (float) $record->raw_avg;
            if ($prevRawAvg === null || abs($rawAvg - $prevRawAvg) > 1e-9) {
                $rank = $index + 1;
                $prevRawAvg = $rawAvg;
            }

            $decodedScores = is_string($record->paper_scores)
                ? json_decode($record->paper_scores, true)
                : (is_array($record->paper_scores) ? $record->paper_scores : []);

            $rows[] = [
                'row_num' => $index + 1,
                'position' => $gender === null ? (int) $record->position : $rank,
                'student_id' => (int) $record->student_id,
                'school_id' => (int) $record->school_id,
                'adm' => (string) $record->admission_number,
                'name' => (string) $record->student_name,
                'school' => (string) $record->school_name,
                'stream' => (string) ($record->stream_name ?? ''),
                'gender' => $record->gender,
                'paper_scores' => is_array($decodedScores) ? $decodedScores : [],
                'avg' => (int) $record->avg,
                'grade' => $record->grade,
            ];
        }

        return $rows;
    }

    /**
     * Return cached, paginated school-specific performance analysis derived from the active snapshot.
     * Reconciles directly with School Ranking (Entry, Mean Points, Mean Grade) and avoids recomputation.
     */
    public function getSchoolPerformancePayload(
        Exam $exam,
        int $schoolId,
        ?ExamResultSnapshot $snapshot = null,
        int $page = 1,
        int $perPage = 50,
        string $search = '',
    ): array {
        $snapshot ??= $this->getActiveSnapshot($exam);

        if ($this->snapshotNeedsSchoolPerformanceUpgrade($snapshot)) {
            $upgraded = $this->build($exam->id, null, 'school_performance_upgrade');
            if ($upgraded && $upgraded->status === ExamResultSnapshot::STATUS_READY) {
                $snapshot = $upgraded;
            }
        }

        $cacheKey = $this->schoolPerformanceCacheKey($exam, $schoolId, (int) $snapshot->version);
        $cachedSchoolData = null;

        try {
            $candidate = Cache::store($this->cacheStoreName())->get($cacheKey);
            if (is_array($candidate) && (int) ($candidate['version'] ?? -1) === (int) $snapshot->version) {
                $cachedSchoolData = $candidate;
            }
        } catch (Throwable $e) {
            Log::warning("School performance cache read failed for exam {$exam->id}, school {$schoolId}: {$e->getMessage()}");
        }

        if ($cachedSchoolData === null) {
            $cachedSchoolData = $this->buildSchoolPerformanceCacheEntry($exam, $schoolId, $snapshot);
            $this->putSchoolPerformanceCache($exam->id, $cacheKey, $cachedSchoolData);
        }

        $allStudents = $cachedSchoolData['students'];
        $term = mb_strtolower(trim($search));

        if ($term !== '') {
            $filtered = array_values(array_filter(
                $allStudents,
                static function (array $row) use ($term): bool {
                    return str_contains(mb_strtolower((string) $row['adm']), $term)
                        || str_contains(mb_strtolower((string) $row['name']), $term)
                        || str_contains(mb_strtolower((string) ($row['stream'] ?? '')), $term);
                }
            ));
        } else {
            $filtered = $allStudents;
        }

        $perPage = max(10, min(200, $perPage));
        $totalFiltered = count($filtered);
        $lastPage = max(1, (int) ceil($totalFiltered / $perPage));
        $currentPage = max(1, min($page, $lastPage));
        $offset = ($currentPage - 1) * $perPage;
        $pageItems = array_slice($filtered, $offset, $perPage);

        return [
            'version' => $cachedSchoolData['version'],
            'computed_at' => $cachedSchoolData['computed_at'],
            'computed_at_human' => $cachedSchoolData['computed_at_human'],
            'overview' => $cachedSchoolData['overview'],
            'papers' => $cachedSchoolData['papers'],
            'students' => [
                'data' => $pageItems,
                'meta' => [
                    'current_page' => $currentPage,
                    'per_page' => $perPage,
                    'last_page' => $lastPage,
                    'total' => $totalFiltered,
                    'total_eligible' => count($allStudents),
                    'from' => $totalFiltered > 0 ? $offset + 1 : 0,
                    'to' => $totalFiltered > 0 ? $offset + count($pageItems) : 0,
                    'search' => trim($search),
                ],
            ],
        ];
    }

    /**
     * Extract and normalize a single school's precomputed overview, paper metrics, and ranked students
     * straight from the active snapshot's materialized student table (zero raw mark queries).
     */
    private function buildSchoolPerformanceCacheEntry(Exam $exam, int $schoolId, ExamResultSnapshot $snapshot): array
    {
        $schools = is_array($snapshot->school_rankings) ? $snapshot->school_rankings : [];
        $schoolRow = null;

        foreach ($schools as $row) {
            if ((int) ($row['school_id'] ?? 0) === $schoolId) {
                $schoolRow = $row;
                break;
            }
        }

        $entry = (int) ($schoolRow['total_students'] ?? 0);
        $hasEntries = $entry > 0;

        $overview = [
            'school_id' => $schoolId,
            'position' => $hasEntries ? ($schoolRow['position'] ?? null) : null,
            'participating_schools_count' => (int) $snapshot->participating_schools_count,
            'entry' => $entry,
            'male_students' => (int) ($schoolRow['male_students'] ?? 0),
            'female_students' => (int) ($schoolRow['female_students'] ?? 0),
            'mean_score' => number_format((float) ($schoolRow['mean_score'] ?? 0), 4, '.', ''),
            'mean_grade' => $hasEntries ? ($schoolRow['mean_grade'] ?? null) : null,
            'pass_percentage' => number_format((float) ($schoolRow['pass_percentage'] ?? 0), 2, '.', ''),
        ];

        $papers = [];
        $rawPapers = is_array($schoolRow['paper_performance'] ?? null)
            ? $schoolRow['paper_performance']
            : (is_array($snapshot->paper_performance) ? $snapshot->paper_performance : []);

        foreach ($rawPapers as $paper) {
            $eligible = (int) ($paper['eligible_students_count'] ?? 0);
            $papers[] = [
                'id' => (int) ($paper['id'] ?? 0),
                'name' => (string) ($paper['name'] ?? ''),
                'code' => $paper['code'] ?? null,
                'position' => (int) ($paper['position'] ?? 0),
                'out_of' => (int) ($paper['out_of'] ?? 100),
                'percentage_contribution' => (float) ($paper['percentage_contribution'] ?? 0),
                'eligible_students_count' => $eligible,
                'mean_score' => number_format((float) ($paper['mean_score'] ?? 0), 4, '.', ''),
                'mean_grade' => $eligible > 0 ? ($paper['mean_grade'] ?? null) : null,
                'pass_percentage' => number_format((float) ($paper['pass_percentage'] ?? 0), 2, '.', ''),
            ];
        }

        usort($papers, static fn (array $a, array $b) => $a['position'] <=> $b['position'] ?: $a['id'] <=> $b['id']);

        $schoolStudents = [];

        // Prefer indexed materialized rows from exam_result_snapshot_students (handles 10k+ exams fast)
        $hasMaterialized = DB::table('exam_result_snapshot_students')
            ->where('snapshot_id', $snapshot->id)
            ->exists();

        if ($hasMaterialized) {
            $gradings = Grading::where('grading_system_id', $exam->grading_system_id)
                ->orderByDesc('min_score')
                ->orderByDesc('points')
                ->get(['grade', 'min_score', 'max_score', 'points']);
            $scoreToBand = $gradings->isNotEmpty() ? $this->resultService->buildScoreLookup($gradings) : [];
            $paperOutOfMap = [];
            foreach ($papers as $p) {
                $paperOutOfMap[$p['id']] = max(1, (int) $p['out_of']);
            }

            $records = DB::table('exam_result_snapshot_students')
                ->where('snapshot_id', $snapshot->id)
                ->where('school_id', $schoolId)
                ->orderBy('row_num')
                ->get([
                    'student_id',
                    'admission_number',
                    'student_name',
                    'stream_name',
                    'gender',
                    'paper_scores',
                    'raw_avg',
                    'avg',
                    'grade',
                    'points',
                ]);

            foreach ($records as $record) {
                $rawScores = is_string($record->paper_scores)
                    ? json_decode($record->paper_scores, true)
                    : (is_array($record->paper_scores) ? $record->paper_scores : []);

                $paperBreakdown = [];
                if (is_array($rawScores)) {
                    foreach ($rawScores as $paperId => $rawScore) {
                        $pid = (int) $paperId;
                        $scoreInt = (int) $rawScore;
                        $paperGrade = null;
                        if (! empty($scoreToBand)) {
                            $outOf = $paperOutOfMap[$pid] ?? 100;
                            $pct = $this->resultService->clampScore((int) round(($scoreInt / $outOf) * 100));
                            $paperGrade = $scoreToBand[$pct]->grade ?? null;
                        }
                        $paperBreakdown[$pid] = [
                            'score' => $scoreInt,
                            'grade' => $paperGrade,
                        ];
                    }
                }

                $rawAvg = (float) $record->raw_avg;
                $schoolStudents[] = [
                    'id' => (int) $record->student_id,
                    'adm' => (string) $record->admission_number,
                    'name' => (string) $record->student_name,
                    'stream' => (string) ($record->stream_name ?? ''),
                    'gender' => $record->gender,
                    'papers' => $paperBreakdown,
                    'raw_avg' => $rawAvg,
                    'avg' => (int) $record->avg,
                    'grade' => $record->grade,
                    'points' => (int) $record->points,
                ];
            }
        } else {
            // Legacy JSON fallback for pre-migration snapshots
            $allStandings = is_array($snapshot->student_standings) ? $snapshot->student_standings : [];
            foreach ($allStandings as $student) {
                if ((int) ($student['school_id'] ?? 0) !== $schoolId) {
                    continue;
                }

                $rawAvg = isset($student['raw_avg']) ? (float) $student['raw_avg'] : (float) ($student['avg'] ?? 0);

                $schoolStudents[] = [
                    'id' => (int) ($student['id'] ?? 0),
                    'adm' => (string) ($student['adm'] ?? ''),
                    'name' => (string) ($student['name'] ?? ''),
                    'stream' => (string) ($student['stream'] ?? ''),
                    'gender' => $student['gender'] ?? null,
                    'papers' => is_array($student['papers'] ?? null) ? $student['papers'] : [],
                    'raw_avg' => $rawAvg,
                    'avg' => (int) ($student['avg'] ?? round($rawAvg)),
                    'grade' => $student['grade'] ?? null,
                    'points' => (int) ($student['points'] ?? 0),
                ];
            }
        }

        // Deterministic school-specific ranking using unrounded average descending
        usort($schoolStudents, static function (array $a, array $b): int {
            return $b['raw_avg'] <=> $a['raw_avg']
                ?: $b['avg'] <=> $a['avg']
                ?: $b['points'] <=> $a['points']
                ?: strcmp($a['adm'], $b['adm'])
                ?: $a['id'] <=> $b['id'];
        });

        $prevRawAvg = null;
        $position = 0;
        foreach ($schoolStudents as $index => &$studentRow) {
            if ($prevRawAvg === null || abs($studentRow['raw_avg'] - $prevRawAvg) > 1e-9) {
                $position = $index + 1;
                $prevRawAvg = $studentRow['raw_avg'];
            }
            $studentRow['position'] = $position;
        }
        unset($studentRow);

        return [
            'version' => (int) $snapshot->version,
            'computed_at' => $snapshot->computed_at?->toIso8601String(),
            'computed_at_human' => $snapshot->computed_at?->diffForHumans(),
            'overview' => $overview,
            'papers' => $papers,
            'students' => $schoolStudents,
        ];
    }

    /**
     * Compute, materialize student ranking rows in batches, and publish a snapshot version safely
     * under a per-exam concurrency lock and pessimistic row locks.
     */
    public function build(int $examId, ?int $snapshotId = null, string $triggerReason = 'manual'): ?ExamResultSnapshot
    {
        $lock = null;
        $lockAcquired = false;

        try {
            $lock = Cache::store($this->cacheStoreName())->lock(
                "exam:{$examId}:snapshot_build_lock",
                self::SNAPSHOT_BUILD_LOCK_SECONDS
            );
            $lockAcquired = $lock->block(15);
        } catch (Throwable $e) {
            // Proceed safely under DB transaction locks if cache lock backend is unavailable
            Log::warning("Snapshot build lock unavailable for exam {$examId}: {$e->getMessage()}");
            $lock = null;
        }

        try {
            if ($lock !== null && ! $lockAcquired) {
                $existingReady = ExamResultSnapshot::where('exam_id', $examId)
                    ->where('is_current', true)
                    ->where('status', ExamResultSnapshot::STATUS_READY)
                    ->latest('version')
                    ->first();

                if ($existingReady) {
                    return $existingReady;
                }
            }

            return $this->executeBuild($examId, $snapshotId, $triggerReason);
        } finally {
            if ($lock !== null && $lockAcquired) {
                try {
                    $lock->release();
                } catch (Throwable) {
                    // Ignore release failures after TTL expiration
                }
            }
        }
    }

    private function executeBuild(int $examId, ?int $snapshotId, string $triggerReason): ?ExamResultSnapshot
    {
        $exam = Exam::find($examId);
        if (! $exam) {
            $this->forgetCache($examId);
            return null;
        }

        $snapshot = DB::transaction(function () use ($examId, $snapshotId, $triggerReason) {
            Exam::whereKey($examId)->lockForUpdate()->first();

            $existing = $snapshotId
                ? ExamResultSnapshot::where('exam_id', $examId)->whereKey($snapshotId)->lockForUpdate()->first()
                : null;

            if ($existing) {
                if ($existing->status === ExamResultSnapshot::STATUS_READY) {
                    return $existing;
                }

                $existing->update([
                    'status' => ExamResultSnapshot::STATUS_PROCESSING,
                    'error_message' => null,
                ]);
                return $existing;
            }

            $nextVersion = ((int) ExamResultSnapshot::where('exam_id', $examId)->lockForUpdate()->max('version')) + 1;

            return ExamResultSnapshot::create([
                'exam_id' => $examId,
                'version' => $nextVersion,
                'status' => ExamResultSnapshot::STATUS_PROCESSING,
                'is_current' => false,
                'trigger_reason' => $triggerReason,
            ]);
        });

        if ($snapshot->status === ExamResultSnapshot::STATUS_READY) {
            return $snapshot;
        }

        try {
            $computed = $this->resultService->compute($exam);
            $studentStandings = $computed['student_standings'] ?? [];
            $schoolMetaById = [];

            foreach ($computed['school_rankings'] ?? [] as $schoolRow) {
                $schoolMetaById[(int) ($schoolRow['school_id'] ?? 0)] = [
                    'name' => (string) ($schoolRow['name'] ?? ''),
                    'slug' => isset($schoolRow['slug']) ? (string) $schoolRow['slug'] : null,
                ];
            }

            // Materialize student ranking rows into indexed table BEFORE marking snapshot ready/current
            $this->persistStudentRankingRows($snapshot->id, $examId, $studentStandings, $schoolMetaById);

            // Free student standings array from memory and avoid writing a massive JSON blob
            // into exam_result_snapshots (prevents max_allowed_packet failures at 10,000+ students).
            unset($studentStandings);
            $computed['student_standings'] = null;

            $finalSnapshot = DB::transaction(function () use ($examId, $snapshot, $computed) {
                $lockedSnapshots = ExamResultSnapshot::where('exam_id', $examId)
                    ->lockForUpdate()
                    ->get(['id', 'version', 'is_current']);
                $maxVersion = (int) $lockedSnapshots->max('version');
                $isLatestVersion = $snapshot->version >= $maxVersion;

                if ($isLatestVersion) {
                    ExamResultSnapshot::where('exam_id', $examId)
                        ->where('id', '!=', $snapshot->id)
                        ->where('is_current', true)
                        ->update(['is_current' => false]);
                }

                $snapshot->update([
                    ...$computed,
                    'status' => ExamResultSnapshot::STATUS_READY,
                    'is_current' => $isLatestVersion,
                    'error_message' => null,
                    'computed_at' => now(),
                ]);

                return $snapshot->fresh();
            });

            if ($finalSnapshot && $finalSnapshot->is_current) {
                $this->forgetCache($examId);
                $this->putCache($finalSnapshot);
            }

            return $finalSnapshot;
        } catch (Throwable $e) {
            ExamResultSnapshotStudent::where('snapshot_id', $snapshot->id)->delete();

            $snapshot->update([
                'status' => ExamResultSnapshot::STATUS_FAILED,
                'is_current' => false,
                'error_message' => $e->getMessage(),
            ]);

            throw $e;
        }
    }

    /**
     * Bulk insert globally ranked student rows in driver-safe chunks without loading extra models.
     */
    private function persistStudentRankingRows(
        int $snapshotId,
        int $examId,
        array $studentStandings,
        array $schoolMetaById,
    ): void {
        ExamResultSnapshotStudent::where('snapshot_id', $snapshotId)->delete();

        if (empty($studentStandings)) {
            return;
        }

        // SQLite < 3.32 caps bound parameters at 999 (16 cols * 50 = 800); MySQL handles 500 * 16 = 8,000 easily
        $chunkSize = DB::connection()->getDriverName() === 'sqlite' ? 50 : 500;
        $batch = [];
        $rowNum = 0;

        foreach ($studentStandings as $student) {
            $rowNum++;
            $schoolId = (int) ($student['school_id'] ?? 0);
            $schoolMeta = $schoolMetaById[$schoolId] ?? ['name' => '', 'slug' => null];

            $rawPaperScores = [];
            if (is_array($student['papers'] ?? null)) {
                foreach ($student['papers'] as $paperId => $paperData) {
                    $rawPaperScores[(string) $paperId] = (int) (is_array($paperData) ? ($paperData['score'] ?? 0) : $paperData);
                }
            }

            $batch[] = [
                'snapshot_id' => $snapshotId,
                'exam_id' => $examId,
                'row_num' => $rowNum,
                'position' => (int) ($student['pos'] ?? $rowNum),
                'student_id' => (int) ($student['id'] ?? 0),
                'school_id' => $schoolId,
                'admission_number' => (string) ($student['adm'] ?? ''),
                'student_name' => (string) ($student['name'] ?? ''),
                'school_name' => $schoolMeta['name'],
                'school_slug' => $schoolMeta['slug'],
                'stream_name' => ($student['stream'] ?? '') !== '' ? (string) $student['stream'] : null,
                'gender' => isset($student['gender']) && $student['gender'] !== '' ? (string) $student['gender'] : null,
                'paper_scores' => json_encode($rawPaperScores, JSON_THROW_ON_ERROR),
                'raw_avg' => round((float) ($student['raw_avg'] ?? $student['avg'] ?? 0), 6),
                'avg' => (int) ($student['avg'] ?? 0),
                'grade' => $student['grade'] ?? null,
                'points' => (int) ($student['points'] ?? 0),
            ];

            if (count($batch) >= $chunkSize) {
                DB::table('exam_result_snapshot_students')->insert($batch);
                $batch = [];
            }
        }

        if (! empty($batch)) {
            DB::table('exam_result_snapshot_students')->insert($batch);
        }
    }

    private function buildStudentRankingMeta(ExamResultSnapshot $snapshot): array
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

        $totalEligible = (int) $snapshot->total_students_count;

        return [
            'version' => (int) $snapshot->version,
            'snapshot_id' => (int) $snapshot->id,
            'computed_at' => $snapshot->computed_at?->toIso8601String(),
            'computed_at_human' => $snapshot->computed_at?->diffForHumans(),
            'total_eligible' => $totalEligible,
            'per_page' => self::OVERALL_RANKING_PER_PAGE,
            'last_page' => max(1, (int) ceil($totalEligible / self::OVERALL_RANKING_PER_PAGE)),
            'papers' => $papers,
        ];
    }

    /**
     * Live-search eligible students in this examination by admission number (scoped to a school when provided).
     */
    public function searchStudentsInSnapshot(
        Exam $exam,
        ExamResultSnapshot $snapshot,
        string $query,
        ?int $schoolId = null,
        int $limit = 10
    ): array {
        $trimmed = trim($query);
        if ($trimmed === '') {
            return [];
        }

        $escaped = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], mb_strtolower($trimmed));
        $pattern = "%{$escaped}%";

        $rows = DB::table('exam_result_snapshot_students')
            ->where('snapshot_id', $snapshot->id)
            ->when($schoolId !== null, fn ($q) => $q->where('school_id', $schoolId))
            ->whereRaw('LOWER(admission_number) LIKE ?', [$pattern])
            ->orderByRaw('CASE WHEN LOWER(admission_number) = ? THEN 0 ELSE 1 END', [mb_strtolower($trimmed)])
            ->orderBy('row_num')
            ->limit($limit)
            ->get([
                'student_id',
                'school_id',
                'admission_number',
                'student_name',
                'school_name',
                'stream_name',
                'gender',
            ]);

        return $rows->map(fn (object $row) => [
            'student_id' => (int) $row->student_id,
            'school_id' => (int) $row->school_id,
            'adm' => (string) $row->admission_number,
            'name' => (string) $row->student_name,
            'school' => (string) $row->school_name,
            'stream' => $row->stream_name !== null && $row->stream_name !== '' ? (string) $row->stream_name : '—',
            'gender' => $row->gender !== null && $row->gender !== '' ? (string) $row->gender : '—',
            'result_url' => route('exams.results.students.show', [$exam->id, $exam->slug, (int) $row->student_id]),
        ])->values()->all();
    }

    /**
     * Build a single student's complete result breakdown from the active snapshot,
     * including per-paper marks & grades, average, overall grade, school position, and overall position.
     */
    public function getSingleStudentResultPayload(
        Exam $exam,
        ExamResultSnapshot $snapshot,
        int $studentId
    ): ?array {
        $record = DB::table('exam_result_snapshot_students')
            ->where('snapshot_id', $snapshot->id)
            ->where('student_id', $studentId)
            ->first([
                'student_id',
                'school_id',
                'position',
                'admission_number',
                'student_name',
                'school_name',
                'stream_name',
                'gender',
                'paper_scores',
                'raw_avg',
                'avg',
                'grade',
                'points',
            ]);

        if (! $record) {
            return null;
        }

        $meta = $this->buildStudentRankingMeta($snapshot);
        $papers = $meta['papers'];

        $gradings = Grading::where('grading_system_id', $exam->grading_system_id)
            ->orderByDesc('min_score')
            ->orderByDesc('points')
            ->get(['grade', 'min_score', 'max_score', 'points']);
        $scoreToBand = $gradings->isNotEmpty() ? $this->resultService->buildScoreLookup($gradings) : [];

        $rawScores = is_string($record->paper_scores)
            ? json_decode($record->paper_scores, true)
            : (is_array($record->paper_scores) ? $record->paper_scores : []);
        $rawScores = is_array($rawScores) ? $rawScores : [];

        $paperResults = [];
        foreach ($papers as $paper) {
            $pid = (int) $paper['id'];
            $outOf = max(1, (int) ($paper['out_of'] ?? 100));
            $score = array_key_exists((string) $pid, $rawScores)
                ? (int) $rawScores[(string) $pid]
                : (array_key_exists($pid, $rawScores) ? (int) $rawScores[$pid] : null);

            $paperGrade = null;
            if ($score !== null && ! empty($scoreToBand)) {
                $pct = $this->resultService->clampScore((int) round(($score / $outOf) * 100));
                $paperGrade = $scoreToBand[$pct]->grade ?? null;
            }

            $paperResults[] = [
                'id' => $pid,
                'name' => $paper['name'],
                'out_of' => $outOf,
                'score' => $score,
                'grade' => $paperGrade ?? '—',
            ];
        }

        $schoolTotal = (int) DB::table('exam_result_snapshot_students')
            ->where('snapshot_id', $snapshot->id)
            ->where('school_id', $record->school_id)
            ->count();

        $schoolPosition = 1 + (int) DB::table('exam_result_snapshot_students')
            ->where('snapshot_id', $snapshot->id)
            ->where('school_id', $record->school_id)
            ->where('position', '<', (int) $record->position)
            ->count();

        return [
            'student_id' => (int) $record->student_id,
            'school_id' => (int) $record->school_id,
            'adm' => (string) $record->admission_number,
            'name' => (string) $record->student_name,
            'school' => (string) $record->school_name,
            'stream' => $record->stream_name !== null && $record->stream_name !== '' ? (string) $record->stream_name : '—',
            'gender' => $record->gender !== null && $record->gender !== '' ? (string) $record->gender : '—',
            'raw_avg' => round((float) $record->raw_avg, 2),
            'avg' => (int) $record->avg,
            'grade' => $record->grade ?? '—',
            'points' => (int) $record->points,
            'school_position' => $schoolPosition,
            'school_total' => $schoolTotal,
            'overall_position' => (int) $record->position,
            'overall_total' => (int) $snapshot->total_students_count,
            'papers' => $paperResults,
        ];
    }

    public function toResultsPayload(ExamResultSnapshot $snapshot): array
    {
        return [
            'version' => $snapshot->version,
            'status' => $snapshot->status,
            'computed_at' => $snapshot->computed_at,
            'participating_schools_count' => (int) $snapshot->participating_schools_count,
            'total_students_count' => (int) $snapshot->total_students_count,
            'male_students_count' => (int) $snapshot->male_students_count,
            'female_students_count' => (int) $snapshot->female_students_count,
            'mean_score' => number_format((float) ($snapshot->mean_score ?? 0), 4, '.', ''),
            'mean_grade' => $snapshot->mean_grade,
            'pass_percentage' => number_format((float) ($snapshot->pass_percentage ?? 0), 2, '.', ''),
            'paper_performance' => $snapshot->paper_performance ?? [],
        ];
    }

    private function snapshotNeedsRankingUpgrade(Exam $exam, ExamResultSnapshot $snapshot): bool
    {
        $schools = $snapshot->school_rankings;
        if (! is_array($schools)) {
            return true;
        }

        if (count($schools) === 0) {
            return (int) $snapshot->participating_schools_count > 0;
        }

        if (count($schools) < (int) $snapshot->participating_schools_count) {
            return true;
        }

        $first = $schools[0];

        return ! is_array($first)
            || ! array_key_exists('grades', $first)
            || ! array_key_exists('mean_points', $first);
    }

    private function snapshotNeedsStudentRankingsUpgrade(ExamResultSnapshot $snapshot): bool
    {
        if ((int) $snapshot->total_students_count <= 0) {
            return false;
        }

        return ! DB::table('exam_result_snapshot_students')
            ->where('snapshot_id', $snapshot->id)
            ->exists();
    }

    private function snapshotNeedsStreamAnalysisUpgrade(int $schoolId, ExamResultSnapshot $snapshot): bool
    {
        $schools = is_array($snapshot->school_rankings) ? $snapshot->school_rankings : [];
        $schoolRow = null;

        foreach ($schools as $row) {
            if ((int) ($row['school_id'] ?? 0) === $schoolId) {
                $schoolRow = $row;
                break;
            }
        }

        if ($schoolRow === null) {
            return false;
        }

        $streams = $schoolRow['streams'] ?? null;
        if (! is_array($streams)) {
            return true;
        }

        if (empty($streams)) {
            return (int) ($schoolRow['total_students'] ?? 0) > 0;
        }

        $first = $streams[0];

        return ! is_array($first)
            || ! array_key_exists('grades', $first)
            || ! array_key_exists('mean_points', $first)
            || ! array_key_exists('position', $first);
    }

    private function snapshotNeedsSchoolPerformanceUpgrade(ExamResultSnapshot $snapshot): bool
    {
        if ($this->snapshotNeedsRankingUpgrade($snapshot->exam ?? new Exam(), $snapshot)) {
            return true;
        }

        $schools = is_array($snapshot->school_rankings) ? $snapshot->school_rankings : [];
        if (! empty($schools) && (! is_array($schools[0]) || ! array_key_exists('paper_performance', $schools[0]))) {
            return true;
        }

        if ((int) $snapshot->total_students_count > 0) {
            $hasMaterialized = DB::table('exam_result_snapshot_students')
                ->where('snapshot_id', $snapshot->id)
                ->exists();

            if ($hasMaterialized) {
                return false;
            }
        }

        $standings = is_array($snapshot->student_standings) ? $snapshot->student_standings : [];
        if (! empty($standings)) {
            $firstStudent = $standings[0];
            if (
                ! is_array($firstStudent)
                || ! array_key_exists('papers', $firstStudent)
                || ! array_key_exists('raw_avg', $firstStudent)
                || ! array_key_exists('stream', $firstStudent)
            ) {
                return true;
            }
        }

        return false;
    }

    private function putCache(ExamResultSnapshot $snapshot): void
    {
        try {
            $cacheable = clone $snapshot;
            $cacheable->setRelations([]);

            Cache::store($this->cacheStoreName())->put(
                $this->cacheKey($snapshot->exam_id),
                $cacheable,
                now()->addHours(self::CACHE_TTL_HOURS)
            );
        } catch (Throwable $e) {
            Log::warning("Cache write failed for exam {$snapshot->exam_id}: {$e->getMessage()}");
        }
    }

    private function putSchoolRankingCache(int $examId, string $rankingKey, array $payload): void
    {
        try {
            $store = Cache::store($this->cacheStoreName());
            $expiresAt = now()->addHours(self::CACHE_TTL_HOURS);

            $previousKey = $store->get($this->schoolRankingPointerKey($examId));
            if (is_string($previousKey) && $previousKey !== '' && $previousKey !== $rankingKey) {
                $store->forget($previousKey);
            }

            $store->put($rankingKey, $payload, $expiresAt);
            $store->put($this->schoolRankingPointerKey($examId), $rankingKey, $expiresAt);
        } catch (Throwable $e) {
            Log::warning("School ranking cache write failed for exam {$examId}: {$e->getMessage()}");
        }
    }

    private function putSchoolPerformanceCache(int $examId, string $cacheKey, array $payload): void
    {
        try {
            $store = Cache::store($this->cacheStoreName());
            $expiresAt = now()->addHours(self::CACHE_TTL_HOURS);

            $keys = $store->get($this->schoolPerformancePointerKey($examId));
            $keys = is_array($keys) ? $keys : [];
            if (! in_array($cacheKey, $keys, true)) {
                $keys[] = $cacheKey;
            }

            $store->put($cacheKey, $payload, $expiresAt);
            $store->put($this->schoolPerformancePointerKey($examId), $keys, $expiresAt);
        } catch (Throwable $e) {
            Log::warning("School performance cache write failed for exam {$examId}: {$e->getMessage()}");
        }
    }

    private function putStudentRankingCache(int $examId, string $cacheKey, array $payload): void
    {
        try {
            $store = Cache::store($this->cacheStoreName());
            $expiresAt = now()->addHours(self::CACHE_TTL_HOURS);

            $keys = $store->get($this->studentRankingPointerKey($examId));
            $keys = is_array($keys) ? $keys : [];
            if (! in_array($cacheKey, $keys, true)) {
                $keys[] = $cacheKey;
            }

            $store->put($cacheKey, $payload, $expiresAt);
            $store->put($this->studentRankingPointerKey($examId), $keys, $expiresAt);
        } catch (Throwable $e) {
            Log::warning("Student ranking cache write failed for exam {$examId}: {$e->getMessage()}");
        }
    }

    private function putTopStudentsCache(int $examId, string $cacheKey, array $payload): void
    {
        try {
            $store = Cache::store($this->cacheStoreName());
            $expiresAt = now()->addHours(self::CACHE_TTL_HOURS);

            $previousKey = $store->get($this->topStudentsPointerKey($examId));
            if (is_string($previousKey) && $previousKey !== '' && $previousKey !== $cacheKey) {
                $store->forget($previousKey);
            }

            $store->put($cacheKey, $payload, $expiresAt);
            $store->put($this->topStudentsPointerKey($examId), $cacheKey, $expiresAt);
        } catch (Throwable $e) {
            Log::warning("Top students cache write failed for exam {$examId}: {$e->getMessage()}");
        }
    }

    private function putMySchoolResultsCache(int $examId, string $cacheKey, array $payload): void
    {
        try {
            $store = Cache::store($this->cacheStoreName());
            $expiresAt = now()->addHours(self::CACHE_TTL_HOURS);

            $keys = $store->get($this->mySchoolResultsPointerKey($examId));
            $keys = is_array($keys) ? $keys : [];
            if (! in_array($cacheKey, $keys, true)) {
                $keys[] = $cacheKey;
            }

            $store->put($cacheKey, $payload, $expiresAt);
            $store->put($this->mySchoolResultsPointerKey($examId), $keys, $expiresAt);
        } catch (Throwable $e) {
            Log::warning("My school results cache write failed for exam {$examId}: {$e->getMessage()}");
        }
    }
}
