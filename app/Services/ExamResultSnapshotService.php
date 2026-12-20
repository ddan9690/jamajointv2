<?php

namespace App\Services;

use App\Models\Exam;
use App\Models\ExamResultSnapshot;
use App\Models\Grading;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class ExamResultSnapshotService
{
    private const CACHE_TTL_HOURS = 24;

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

    private function schoolRankingPointerKey(int $examId): string
    {
        return "exam:{$examId}:school_ranking:active_key";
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
     * Compute and persist a snapshot version safely under pessimistic locks.
     */
    public function build(int $examId, ?int $snapshotId = null, string $triggerReason = 'manual'): ?ExamResultSnapshot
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

        try {
            $computed = $this->resultService->compute($exam);

            $finalSnapshot = DB::transaction(function () use ($examId, $snapshot, $computed) {
                $lockedSnapshots = ExamResultSnapshot::where('exam_id', $examId)->lockForUpdate()->get();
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
            $snapshot->update([
                'status' => ExamResultSnapshot::STATUS_FAILED,
                'is_current' => false,
                'error_message' => $e->getMessage(),
            ]);

            throw $e;
        }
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
}
