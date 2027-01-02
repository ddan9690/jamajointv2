<?php

namespace App\Services;

use App\Models\Exam;
use App\Models\Grading;
use App\Models\Mark;
use App\Models\Stream;
use App\Models\Student;
use Illuminate\Support\Collection;

class ExamResultService
{
    /**
     * Compute full exam results across eligible students (those with marks in all required exam papers)
     * using chunked queries so 20,000+ student cohorts stay memory-efficient.
     */
    public function compute(Exam $exam): array
    {
        $examPapers = $exam->papers()
            ->join('subject_papers', 'subject_papers.id', '=', 'exam_papers.subject_paper_id')
            ->orderBy('subject_papers.position')
            ->orderBy('exam_papers.id')
            ->select([
                'exam_papers.id',
                'exam_papers.subject_paper_id',
                'exam_papers.out_of',
                'exam_papers.percentage_contribution',
                'subject_papers.name as paper_name',
                'subject_papers.code as paper_code',
                'subject_papers.position as paper_position',
            ])
            ->get();

        $schools = $exam->schools()
            ->with('county:id,name')
            ->orderBy('schools.name')
            ->get(['schools.id', 'schools.name', 'schools.slug', 'schools.type', 'schools.county_id']);

        $gradings = Grading::where('grading_system_id', $exam->grading_system_id)
            ->orderByDesc('min_score')
            ->orderByDesc('points')
            ->get(['grade', 'min_score', 'max_score', 'points']);

        $orderedGrades = $this->orderedGradeLabels($gradings);
        $zeroGradeTemplate = array_fill_keys($orderedGrades, 0);

        $participatingSchoolsCount = $schools->count();

        if ($examPapers->isEmpty() || $schools->isEmpty() || $gradings->isEmpty()) {
            return $this->emptyResult($participatingSchoolsCount, $examPapers, $schools, $zeroGradeTemplate);
        }

        $schoolIds = $schools->pluck('id')->all();
        $paperIds = $examPapers->pluck('id')->all();
        $requiredPaperCount = $examPapers->count();
        $totalContribution = (float) $examPapers->sum('percentage_contribution');

        // Build O(1) score (0..100) -> grading band lookup and grade -> points map
        $scoreToBand = $this->buildScoreLookup($gradings);
        $gradePoints = $gradings->pluck('points', 'grade')->map(fn ($p) => (int) $p)->all();
        $maxSystemPoints = (int) ($gradings->max('points') ?? 0);

        $isPassingBand = static function (?object $band) use ($maxSystemPoints): bool {
            if (! $band) {
                return false;
            }

            if ($maxSystemPoints >= 7) {
                return (int) $band->points >= 7; // C+ (7 points) and above
            }

            return (int) $band->min_score >= 50;
        };

        $schoolStreams = Stream::whereIn('school_id', $schoolIds)
            ->where('form_id', $exam->form_id)
            ->orderBy('name')
            ->get(['id', 'school_id', 'name']);

        $streamsMap = $schoolStreams->pluck('name', 'id')->all();
        $streamsBySchool = $schoolStreams->groupBy('school_id');

        $overallGrades = $zeroGradeTemplate;
        $totalStudents = 0;
        $maleStudents = 0;
        $femaleStudents = 0;
        $passedStudents = 0;

        $schoolStats = [];
        foreach ($schools as $school) {
            $schoolPapers = [];
            foreach ($examPapers as $paper) {
                $schoolPapers[$paper->id] = [
                    'id' => $paper->id,
                    'name' => $paper->paper_name,
                    'code' => $paper->paper_code,
                    'position' => (int) $paper->paper_position,
                    'out_of' => (int) $paper->out_of,
                    'percentage_contribution' => (float) $paper->percentage_contribution,
                    'total' => 0,
                    'passed' => 0,
                    'grades' => [],
                ];
            }

            $initialStreams = [];
            foreach ($streamsBySchool->get($school->id, collect()) as $schoolStream) {
                $initialStreams[$schoolStream->id] = [
                    'stream_id' => $schoolStream->id,
                    'total' => 0,
                    'passed' => 0,
                    'grades' => $zeroGradeTemplate,
                ];
            }

            $schoolStats[$school->id] = [
                'school_id' => $school->id,
                'name' => $school->name,
                'slug' => $school->slug,
                'county' => $school->county?->name,
                'type' => $school->type,
                'total' => 0,
                'male' => 0,
                'female' => 0,
                'passed' => 0,
                'grades' => $zeroGradeTemplate,
                'papers' => $schoolPapers,
                'streams' => $initialStreams,
            ];
        }

        $paperStats = [];
        foreach ($examPapers as $paper) {
            $paperStats[$paper->id] = [
                'id' => $paper->id,
                'name' => $paper->paper_name,
                'code' => $paper->paper_code,
                'position' => (int) $paper->paper_position,
                'out_of' => (int) $paper->out_of,
                'percentage_contribution' => (float) $paper->percentage_contribution,
                'total' => 0,
                'passed' => 0,
                'grades' => [],
            ];
        }

        $studentStandings = [];
        $papersById = $examPapers->keyBy('id');

        // Chunk over participating schools' students in this exam's form
        Student::whereIn('school_id', $schoolIds)
            ->where('form_id', $exam->form_id)
            ->orderBy('id')
            ->select(['id', 'school_id', 'stream_id', 'admission_number', 'name', 'gender'])
            ->chunkById(1000, function ($students) use (
                $exam,
                $paperIds,
                $requiredPaperCount,
                $totalContribution,
                $papersById,
                $streamsMap,
                $scoreToBand,
                $isPassingBand,
                &$overallGrades,
                &$totalStudents,
                &$maleStudents,
                &$femaleStudents,
                &$passedStudents,
                &$schoolStats,
                &$paperStats,
                &$studentStandings
            ) {
                $studentIds = $students->pluck('id')->all();

                $marksByStudent = Mark::where('exam_id', $exam->id)
                    ->whereIn('exam_paper_id', $paperIds)
                    ->whereIn('student_id', $studentIds)
                    ->whereNotNull('score')
                    ->get(['student_id', 'exam_paper_id', 'score'])
                    ->groupBy('student_id');

                foreach ($students as $student) {
                    $studentMarks = $marksByStudent->get($student->id);
                    if (! $studentMarks) {
                        continue;
                    }

                    $paperScores = [];
                    foreach ($studentMarks as $mark) {
                        $paperScores[$mark->exam_paper_id] = (int) $mark->score;
                    }

                    // Eligible students only: must have marks for ALL required papers
                    if (count($paperScores) !== $requiredPaperCount) {
                        continue;
                    }

                    $sid = $student->school_id;
                    $weightedSum = 0.0;
                    $studentPaperBreakdown = [];

                    foreach ($paperScores as $paperId => $rawScore) {
                        $paper = $papersById[$paperId];
                        $outOf = max(1, (int) $paper->out_of);
                        $pctContribution = (float) $paper->percentage_contribution;
                        $effectiveScore = max(0, min($rawScore, $outOf));

                        $weightedSum += ($effectiveScore / $outOf) * $pctContribution;

                        // Per-paper normalized integer percentage & grade
                        $paperPct = $this->clampScore((int) round(($effectiveScore / $outOf) * 100));
                        $paperBand = $scoreToBand[$paperPct];
                        $paperGrade = $paperBand->grade;
                        $paperPassed = $isPassingBand($paperBand);

                        $paperStats[$paperId]['total']++;
                        $paperStats[$paperId]['grades'][$paperGrade] = ($paperStats[$paperId]['grades'][$paperGrade] ?? 0) + 1;
                        if ($paperPassed) {
                            $paperStats[$paperId]['passed']++;
                        }

                        if (isset($schoolStats[$sid]['papers'][$paperId])) {
                            $schoolStats[$sid]['papers'][$paperId]['total']++;
                            $schoolStats[$sid]['papers'][$paperId]['grades'][$paperGrade] =
                                ($schoolStats[$sid]['papers'][$paperId]['grades'][$paperGrade] ?? 0) + 1;
                            if ($paperPassed) {
                                $schoolStats[$sid]['papers'][$paperId]['passed']++;
                            }
                        }

                        $studentPaperBreakdown[$paperId] = [
                            'score' => $rawScore,
                            'grade' => $paperGrade,
                        ];
                    }

                    $overallPct = $totalContribution > 0
                        ? ($weightedSum / $totalContribution) * 100
                        : 0.0;

                    // Round student average to a whole integer (no decimals)
                    $studentAverage = $this->clampScore((int) round($overallPct));
                    $band = $scoreToBand[$studentAverage];
                    $grade = $band->grade;
                    $points = (int) $band->points;
                    $passed = $isPassingBand($band);

                    $totalStudents++;
                    if ($student->gender === 'M') {
                        $maleStudents++;
                    } elseif ($student->gender === 'F') {
                        $femaleStudents++;
                    }
                    if ($passed) {
                        $passedStudents++;
                    }

                    $overallGrades[$grade] = ($overallGrades[$grade] ?? 0) + 1;

                    // School accumulator
                    if (isset($schoolStats[$sid])) {
                        $schoolStats[$sid]['total']++;
                        if ($student->gender === 'M') {
                            $schoolStats[$sid]['male']++;
                        } elseif ($student->gender === 'F') {
                            $schoolStats[$sid]['female']++;
                        }
                        if ($passed) {
                            $schoolStats[$sid]['passed']++;
                        }
                        $schoolStats[$sid]['grades'][$grade] = ($schoolStats[$sid]['grades'][$grade] ?? 0) + 1;

                        $stId = $student->stream_id;
                        if (! isset($schoolStats[$sid]['streams'][$stId])) {
                            $schoolStats[$sid]['streams'][$stId] = [
                                'stream_id' => $stId,
                                'total' => 0,
                                'passed' => 0,
                                'grades' => $zeroGradeTemplate,
                            ];
                        }
                        $schoolStats[$sid]['streams'][$stId]['total']++;
                        if ($passed) {
                            $schoolStats[$sid]['streams'][$stId]['passed']++;
                        }
                        $schoolStats[$sid]['streams'][$stId]['grades'][$grade] =
                            ($schoolStats[$sid]['streams'][$stId]['grades'][$grade] ?? 0) + 1;
                    }

                    $studentStandings[] = [
                        'id' => $student->id,
                        'adm' => $student->admission_number,
                        'name' => $student->name,
                        'gender' => $student->gender,
                        'school_id' => $student->school_id,
                        'stream_id' => $student->stream_id,
                        'stream' => $streamsMap[$student->stream_id] ?? '',
                        'raw_avg' => round($overallPct, 6),
                        'avg' => $studentAverage,
                        'grade' => $grade,
                        'points' => $points,
                        'papers' => $studentPaperBreakdown,
                    ];
                }
            }, 'id');

        // Rank students descending by unrounded average score (tie-aware competition ranking)
        usort($studentStandings, static function (array $a, array $b): int {
            return $b['raw_avg'] <=> $a['raw_avg']
                ?: $b['avg'] <=> $a['avg']
                ?: $b['points'] <=> $a['points']
                ?: strcmp((string) $a['adm'], (string) $b['adm'])
                ?: $a['id'] <=> $b['id'];
        });

        $prevRawAvg = null;
        $rank = 0;
        foreach ($studentStandings as $index => &$row) {
            if ($prevRawAvg === null || abs($row['raw_avg'] - $prevRawAvg) > 1e-9) {
                $rank = $index + 1;
                $prevRawAvg = $row['raw_avg'];
            }
            $row['pos'] = $rank;
        }
        unset($row);

        // Summarize overall papers
        $paperPerformance = [];
        foreach ($paperStats as $pStat) {
            $summary = $this->summarizeGroup($pStat['grades'], $pStat['total'], $gradePoints, $gradings);
            $paperPerformance[] = [
                'id' => $pStat['id'],
                'name' => $pStat['name'],
                'code' => $pStat['code'],
                'position' => $pStat['position'],
                'out_of' => $pStat['out_of'],
                'percentage_contribution' => $pStat['percentage_contribution'],
                'eligible_students_count' => $pStat['total'],
                'mean_score' => $summary['mean_score'],
                'mean_grade' => $summary['mean_grade'],
                'pass_percentage' => $pStat['total'] > 0 ? round(($pStat['passed'] / $pStat['total']) * 100, 2) : 0.0,
            ];
        }

        // Summarize ALL participating schools (including 0-entry schools at the bottom)
        $rankedSchools = [];
        $unrankedSchools = [];

        foreach ($schoolStats as $sStat) {
            $hasEntries = $sStat['total'] > 0;
            $schoolSummary = $this->summarizeGroup($sStat['grades'], $sStat['total'], $gradePoints, $gradings);

            $rankedStreams = [];
            $unrankedStreams = [];
            foreach ($sStat['streams'] as $stStat) {
                $stHasEntries = $stStat['total'] > 0;
                $stGrades = $zeroGradeTemplate;
                foreach ($stStat['grades'] as $stGrade => $stCount) {
                    $stGrades[$stGrade] = (int) $stCount;
                }
                $stSummary = $this->summarizeGroup($stGrades, $stStat['total'], $gradePoints, $gradings);

                $stEntry = [
                    'stream_id' => $stStat['stream_id'],
                    'name' => $streamsMap[$stStat['stream_id']] ?? 'Stream',
                    'has_entries' => $stHasEntries,
                    'total_students' => $stStat['total'],
                    'grades' => $stGrades,
                    'mean_points' => $stSummary['mean_points'],
                    'mean_score' => $stSummary['mean_score'],
                    'mean_grade' => $stHasEntries ? $stSummary['mean_grade'] : null,
                    'pass_percentage' => $stHasEntries ? round(($stStat['passed'] / $stStat['total']) * 100, 2) : 0.0,
                ];

                if ($stHasEntries) {
                    $rankedStreams[] = $stEntry;
                } else {
                    $stEntry['position'] = null;
                    $unrankedStreams[] = $stEntry;
                }
            }

            // Rank streams by full-precision mean_points descending (competition ranking, matching School Ranking)
            usort($rankedStreams, static function (array $a, array $b): int {
                return $b['mean_points'] <=> $a['mean_points']
                    ?: $b['total_students'] <=> $a['total_students']
                    ?: strcmp($a['name'], $b['name']);
            });

            $prevStreamMeanPoints = null;
            $streamRank = 0;
            foreach ($rankedStreams as $stIndex => &$stRow) {
                if ($prevStreamMeanPoints === null || abs($stRow['mean_points'] - $prevStreamMeanPoints) > 1e-12) {
                    $streamRank = $stIndex + 1;
                    $prevStreamMeanPoints = $stRow['mean_points'];
                }
                $stRow['position'] = $streamRank;
            }
            unset($stRow);

            usort($unrankedStreams, static fn (array $a, array $b) => strcmp($a['name'], $b['name']));
            $streamsList = array_merge($rankedStreams, $unrankedStreams);

            $schoolPaperPerformance = [];
            foreach ($sStat['papers'] as $spStat) {
                $spSummary = $this->summarizeGroup($spStat['grades'], $spStat['total'], $gradePoints, $gradings);
                $schoolPaperPerformance[] = [
                    'id' => $spStat['id'],
                    'name' => $spStat['name'],
                    'code' => $spStat['code'],
                    'position' => $spStat['position'],
                    'out_of' => $spStat['out_of'],
                    'percentage_contribution' => $spStat['percentage_contribution'],
                    'eligible_students_count' => $spStat['total'],
                    'mean_score' => $spSummary['mean_score'],
                    'mean_grade' => $spSummary['mean_grade'],
                    'pass_percentage' => $spStat['total'] > 0 ? round(($spStat['passed'] / $spStat['total']) * 100, 2) : 0.0,
                ];
            }

            $entry = [
                'school_id' => $sStat['school_id'],
                'name' => $sStat['name'],
                'slug' => $sStat['slug'],
                'county' => $sStat['county'],
                'type' => $sStat['type'],
                'has_entries' => $hasEntries,
                'total_students' => $sStat['total'],
                'male_students' => $sStat['male'],
                'female_students' => $sStat['female'],
                'passed_students' => $sStat['passed'],
                'grades' => $sStat['grades'],
                'mean_points' => $schoolSummary['mean_points'],
                'mean_score' => $schoolSummary['mean_score'],
                'mean_grade' => $schoolSummary['mean_grade'],
                'pass_percentage' => $hasEntries ? round(($sStat['passed'] / $sStat['total']) * 100, 2) : 0.0,
                'paper_performance' => $schoolPaperPerformance,
                'streams' => $streamsList,
            ];

            if ($hasEntries) {
                $rankedSchools[] = $entry;
            } else {
                $entry['position'] = null;
                $unrankedSchools[] = $entry;
            }
        }

        // Rank schools using UNROUNDED mean_points descending (tie-aware competition ranking)
        usort($rankedSchools, static function (array $a, array $b): int {
            return $b['mean_points'] <=> $a['mean_points']
                ?: $b['total_students'] <=> $a['total_students']
                ?: strcmp($a['name'], $b['name']);
        });

        $prevSchoolMeanPoints = null;
        $schoolRank = 0;
        foreach ($rankedSchools as $index => &$sRow) {
            if ($prevSchoolMeanPoints === null || abs($sRow['mean_points'] - $prevSchoolMeanPoints) > 1e-12) {
                $schoolRank = $index + 1;
                $prevSchoolMeanPoints = $sRow['mean_points'];
            }
            $sRow['position'] = $schoolRank;
        }
        unset($sRow);

        usort($unrankedSchools, static fn (array $a, array $b) => strcmp($a['name'], $b['name']));

        $schoolRankings = array_merge($rankedSchools, $unrankedSchools);

        $overallSummary = $this->summarizeGroup($overallGrades, $totalStudents, $gradePoints, $gradings);

        return [
            'participating_schools_count' => $participatingSchoolsCount,
            'total_students_count' => $totalStudents,
            'male_students_count' => $maleStudents,
            'female_students_count' => $femaleStudents,
            'mean_score' => $overallSummary['mean_score'],
            'mean_grade' => $overallSummary['mean_grade'],
            'pass_percentage' => $totalStudents > 0 ? round(($passedStudents / $totalStudents) * 100, 2) : 0.0,
            'paper_performance' => $paperPerformance,
            'school_rankings' => $schoolRankings,
            'student_standings' => $studentStandings,
        ];
    }

    /**
     * Return unique grade labels ordered from highest min_score (and points) to lowest.
     *
     * @return array<int, string>
     */
    public function orderedGradeLabels(Collection $gradings): array
    {
        return $gradings
            ->pluck('grade')
            ->filter()
            ->unique()
            ->values()
            ->all();
    }

    private function emptyResult(
        int $participatingSchoolsCount,
        Collection $examPapers,
        Collection $schools,
        array $zeroGradeTemplate
    ): array {
        $paperPerformance = $examPapers->map(fn ($p) => [
            'id' => $p->id,
            'name' => $p->paper_name,
            'code' => $p->paper_code,
            'position' => (int) $p->paper_position,
            'out_of' => (int) $p->out_of,
            'percentage_contribution' => (float) $p->percentage_contribution,
            'eligible_students_count' => 0,
            'mean_score' => '0.0000',
            'mean_grade' => null,
            'pass_percentage' => 0.0,
        ])->values()->all();

        $schoolRankings = $schools->map(fn ($school) => [
            'school_id' => $school->id,
            'name' => $school->name,
            'slug' => $school->slug,
            'county' => $school->county?->name,
            'type' => $school->type,
            'has_entries' => false,
            'position' => null,
            'total_students' => 0,
            'male_students' => 0,
            'female_students' => 0,
            'passed_students' => 0,
            'grades' => $zeroGradeTemplate,
            'mean_points' => 0.0,
            'mean_score' => '0.0000',
            'mean_grade' => null,
            'pass_percentage' => 0.0,
            'paper_performance' => $paperPerformance,
            'streams' => [],
        ])->values()->all();

        return [
            'participating_schools_count' => $participatingSchoolsCount,
            'total_students_count' => 0,
            'male_students_count' => 0,
            'female_students_count' => 0,
            'mean_score' => '0.0000',
            'mean_grade' => null,
            'pass_percentage' => 0.0,
            'paper_performance' => $paperPerformance,
            'school_rankings' => $schoolRankings,
            'student_standings' => [],
        ];
    }

    public function buildScoreLookup(Collection $gradings): array
    {
        $lookup = [];
        $fallback = $gradings->last();

        for ($score = 0; $score <= 100; $score++) {
            $matched = $gradings->first(
                static fn ($g) => $score >= (int) $g->min_score && $score <= (int) $g->max_score
            );
            $lookup[$score] = $matched ?: $fallback;
        }

        return $lookup;
    }

    public function summarizeGroup(array $gradeCounts, int $total, array $gradePoints, Collection $gradings): array
    {
        if ($total <= 0) {
            return [
                'mean_points' => 0.0,
                'mean_score' => '0.0000',
                'mean_grade' => null,
            ];
        }

        $totalPoints = 0;
        foreach ($gradeCounts as $grade => $count) {
            $totalPoints += $count * ($gradePoints[$grade] ?? 0);
        }

        $meanPoints = $totalPoints / $total;

        return [
            'mean_points' => $meanPoints,
            'mean_score' => number_format($meanPoints, 4, '.', ''),
            'mean_grade' => $this->resolveMeanGrade($meanPoints, $gradings),
        ];
    }

    private function resolveMeanGrade(float $meanPoints, Collection $gradings): ?string
    {
        if ($gradings->isEmpty()) {
            return null;
        }

        $targetPoints = (int) round($meanPoints);
        $best = null;
        $bestDiff = PHP_INT_MAX;

        foreach ($gradings as $band) {
            $diff = abs((int) $band->points - $targetPoints);
            if ($diff < $bestDiff) {
                $bestDiff = $diff;
                $best = $band;
            }
        }

        return $best?->grade;
    }

    public function clampScore(int $score): int
    {
        return max(0, min(100, $score));
    }
}
