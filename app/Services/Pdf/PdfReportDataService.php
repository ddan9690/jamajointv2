<?php

namespace App\Services\Pdf;

use App\Models\Exam;
use App\Models\Mark;
use App\Models\Stream;
use App\Models\Student;

/**
 * Live, snapshot-free and grading-free data source strictly for PDF reports.
 * Reads directly from exams, exam_papers, schools, streams, students, and marks
 * in chunked queries while preserving exact eligibility, weighting, and tie rules.
 */
class PdfReportDataService
{
    public const TOP_OVERALL_LIMIT = 50;
    public const TOP_GENDER_LIMIT = 20;

    /**
     * Compute live examination data across all participating schools (or scoped to one school).
     * Never queries snapshots or grading-system tables.
     */
    public function computeLiveExamData(Exam $exam, ?int $onlySchoolId = null): array
    {
        $papers = $exam->papers()
            ->join('subject_papers', 'subject_papers.id', '=', 'exam_papers.subject_paper_id')
            ->orderBy('subject_papers.position')
            ->orderBy('exam_papers.id')
            ->select([
                'exam_papers.id',
                'exam_papers.out_of',
                'exam_papers.percentage_contribution',
                'subject_papers.name as paper_name',
                'subject_papers.code as paper_code',
                'subject_papers.position as paper_position',
            ])
            ->get()
            ->map(static fn ($p) => [
                'id' => (int) $p->id,
                'name' => (string) $p->paper_name,
                'code' => $p->paper_code ? (string) $p->paper_code : null,
                'position' => (int) $p->paper_position,
                'out_of' => max(1, (int) $p->out_of),
                'percentage_contribution' => (float) $p->percentage_contribution,
            ])
            ->values()
            ->all();

        $schools = $exam->schools()
            ->orderBy('schools.name')
            ->get(['schools.id', 'schools.name', 'schools.slug']);

        $schoolIds = $schools->pluck('id')->map(static fn ($id) => (int) $id)->all();
        $requiredPaperCount = count($papers);
        $paperIds = array_column($papers, 'id');
        $papersById = [];
        $totalContribution = 0.0;
        foreach ($papers as $paper) {
            $papersById[$paper['id']] = $paper;
            $totalContribution += $paper['percentage_contribution'];
        }

        if ($requiredPaperCount === 0 || empty($schoolIds)) {
            return [
                'papers' => $papers,
                'schools' => $schools->map(fn ($s) => [
                    'school_id' => (int) $s->id,
                    'name' => (string) $s->name,
                    'slug' => (string) $s->slug,
                    'has_entries' => false,
                    'position' => null,
                    'entry' => 0,
                    'mean_points' => 0.0,
                    'mean_score' => '0.0000',
                    'papers' => array_map(fn ($p) => [
                        'id' => $p['id'],
                        'name' => $p['name'],
                        'code' => $p['code'],
                        'out_of' => $p['out_of'],
                        'entry' => 0,
                        'mean_score' => '0.0000',
                    ], $papers),
                    'streams' => [],
                ])->values()->all(),
                'overall' => [
                    'entry' => 0,
                    'mean_score' => '0.0000',
                ],
                'students' => [],
            ];
        }

        $schoolStreams = Stream::whereIn('school_id', $schoolIds)
            ->where('form_id', $exam->form_id)
            ->orderBy('name')
            ->get(['id', 'school_id', 'name']);

        $streamsMap = $schoolStreams->pluck('name', 'id')->all();
        $streamsBySchool = $schoolStreams->groupBy('school_id');

        $schoolMeta = [];
        $schoolStats = [];
        foreach ($schools as $school) {
            $sid = (int) $school->id;
            $schoolMeta[$sid] = [
                'name' => (string) $school->name,
                'slug' => (string) $school->slug,
            ];

            $initPapers = [];
            foreach ($papers as $paper) {
                $initPapers[$paper['id']] = [
                    'id' => $paper['id'],
                    'name' => $paper['name'],
                    'code' => $paper['code'],
                    'out_of' => $paper['out_of'],
                    'entry' => 0,
                    'pct_sum' => 0.0,
                ];
            }

            $initStreams = [];
            foreach ($streamsBySchool->get($sid, collect()) as $st) {
                $initStreams[(int) $st->id] = [
                    'stream_id' => (int) $st->id,
                    'name' => (string) $st->name,
                    'entry' => 0,
                    'pct_sum' => 0.0,
                ];
            }

            $schoolStats[$sid] = [
                'school_id' => $sid,
                'name' => (string) $school->name,
                'slug' => (string) $school->slug,
                'entry' => 0,
                'pct_sum' => 0.0,
                'papers' => $initPapers,
                'streams' => $initStreams,
            ];
        }

        $overallEntry = 0;
        $overallPctSum = 0.0;
        $studentsList = [];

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
                $schoolMeta,
                $onlySchoolId,
                &$schoolStats,
                &$overallEntry,
                &$overallPctSum,
                &$studentsList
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
                        $paperScores[(int) $mark->exam_paper_id] = (int) $mark->score;
                    }

                    if (count($paperScores) !== $requiredPaperCount) {
                        continue;
                    }

                    $weightedSum = 0.0;
                    $sid = (int) $student->school_id;
                    $stId = (int) $student->stream_id;

                    foreach ($paperScores as $paperId => $rawScore) {
                        $paper = $papersById[$paperId];
                        $outOf = $paper['out_of'];
                        $weightedSum += ($rawScore / $outOf) * $paper['percentage_contribution'];

                        if (isset($schoolStats[$sid]['papers'][$paperId])) {
                            $schoolStats[$sid]['papers'][$paperId]['entry']++;
                            $schoolStats[$sid]['papers'][$paperId]['pct_sum'] += ($rawScore / $outOf) * 100.0;
                        }
                    }

                    $overallPct = $totalContribution > 0
                        ? ($weightedSum / $totalContribution) * 100.0
                        : 0.0;
                    $rawAvg = round($overallPct, 6);
                    $roundedAvg = max(0, min(100, (int) round($overallPct)));

                    $overallEntry++;
                    $overallPctSum += $overallPct;

                    if (isset($schoolStats[$sid])) {
                        $schoolStats[$sid]['entry']++;
                        $schoolStats[$sid]['pct_sum'] += $overallPct;

                        if (! isset($schoolStats[$sid]['streams'][$stId])) {
                            $schoolStats[$sid]['streams'][$stId] = [
                                'stream_id' => $stId,
                                'name' => (string) ($streamsMap[$stId] ?? 'Stream'),
                                'entry' => 0,
                                'pct_sum' => 0.0,
                            ];
                        }
                        $schoolStats[$sid]['streams'][$stId]['entry']++;
                        $schoolStats[$sid]['streams'][$stId]['pct_sum'] += $overallPct;
                    }

                    $studentsList[] = [
                        'id' => (int) $student->id,
                        'school_id' => $sid,
                        'school' => $schoolMeta[$sid]['name'] ?? '',
                        'stream' => (string) ($streamsMap[$stId] ?? ''),
                        'adm' => (string) $student->admission_number,
                        'name' => (string) $student->name,
                        'gender' => $student->gender ? strtoupper((string) $student->gender) : '',
                        'paper_scores' => $paperScores,
                        'raw_avg' => $rawAvg,
                        'avg' => $roundedAvg,
                        '_keep' => $onlySchoolId === null || $sid === $onlySchoolId,
                    ];
                }
            }, 'id');

        usort($studentsList, static function (array $a, array $b): int {
            return $b['raw_avg'] <=> $a['raw_avg']
                ?: $b['avg'] <=> $a['avg']
                ?: strcmp($a['adm'], $b['adm'])
                ?: $a['id'] <=> $b['id'];
        });

        $prevRawAvg = null;
        $globalRank = 0;
        $filteredStudents = [];
        $keepIndex = 0;

        foreach ($studentsList as $index => $row) {
            if ($prevRawAvg === null || abs($row['raw_avg'] - $prevRawAvg) > 1e-9) {
                $globalRank = $index + 1;
                $prevRawAvg = $row['raw_avg'];
            }

            if ($row['_keep']) {
                $keepIndex++;
                unset($row['_keep']);
                $row['row_num'] = $keepIndex;
                $row['position'] = $globalRank;
                $filteredStudents[] = $row;
            }
        }
        unset($studentsList);

        $rankedSchools = [];
        $unrankedSchools = [];

        foreach ($schoolStats as $sStat) {
            $entry = $sStat['entry'];
            $hasEntries = $entry > 0;
            $mean = $hasEntries ? ($sStat['pct_sum'] / $entry) : 0.0;

            $schoolPapers = [];
            foreach ($sStat['papers'] as $pStat) {
                $pEntry = $pStat['entry'];
                $pMean = $pEntry > 0 ? ($pStat['pct_sum'] / $pEntry) : 0.0;
                $schoolPapers[] = [
                    'id' => $pStat['id'],
                    'name' => $pStat['name'],
                    'code' => $pStat['code'],
                    'out_of' => $pStat['out_of'],
                    'entry' => $pEntry,
                    'mean_score' => number_format($pMean, 4, '.', ''),
                ];
            }

            $rankedStreams = [];
            $unrankedStreams = [];
            foreach ($sStat['streams'] as $stStat) {
                $stEntry = $stStat['entry'];
                $stHas = $stEntry > 0;
                $stMean = $stHas ? ($stStat['pct_sum'] / $stEntry) : 0.0;
                $stItem = [
                    'stream_id' => $stStat['stream_id'],
                    'name' => $stStat['name'],
                    'has_entries' => $stHas,
                    'entry' => $stEntry,
                    'mean_points' => $stMean,
                    'mean_score' => number_format($stMean, 4, '.', ''),
                ];
                if ($stHas) {
                    $rankedStreams[] = $stItem;
                } else {
                    $stItem['position'] = null;
                    $unrankedStreams[] = $stItem;
                }
            }

            usort($rankedStreams, static function (array $a, array $b): int {
                return $b['mean_points'] <=> $a['mean_points']
                    ?: $b['entry'] <=> $a['entry']
                    ?: strcmp($a['name'], $b['name']);
            });

            $prevStMean = null;
            $stRank = 0;
            foreach ($rankedStreams as $stIdx => &$stRow) {
                if ($prevStMean === null || abs($stRow['mean_points'] - $prevStMean) > 1e-12) {
                    $stRank = $stIdx + 1;
                    $prevStMean = $stRow['mean_points'];
                }
                $stRow['position'] = $stRank;
            }
            unset($stRow);

            usort($unrankedStreams, static fn (array $a, array $b) => strcmp($a['name'], $b['name']));

            $entryItem = [
                'school_id' => $sStat['school_id'],
                'name' => $sStat['name'],
                'slug' => $sStat['slug'],
                'has_entries' => $hasEntries,
                'entry' => $entry,
                'mean_points' => $mean,
                'mean_score' => number_format($mean, 4, '.', ''),
                'papers' => $schoolPapers,
                'streams' => array_merge($rankedStreams, $unrankedStreams),
            ];

            if ($hasEntries) {
                $rankedSchools[] = $entryItem;
            } else {
                $entryItem['position'] = null;
                $unrankedSchools[] = $entryItem;
            }
        }

        usort($rankedSchools, static function (array $a, array $b): int {
            return $b['mean_points'] <=> $a['mean_points']
                ?: $b['entry'] <=> $a['entry']
                ?: strcmp($a['name'], $b['name']);
        });

        $prevSchoolMean = null;
        $schoolRank = 0;
        foreach ($rankedSchools as $sIdx => &$sRow) {
            if ($prevSchoolMean === null || abs($sRow['mean_points'] - $prevSchoolMean) > 1e-12) {
                $schoolRank = $sIdx + 1;
                $prevSchoolMean = $sRow['mean_points'];
            }
            $sRow['position'] = $schoolRank;
        }
        unset($sRow);

        usort($unrankedSchools, static fn (array $a, array $b) => strcmp($a['name'], $b['name']));

        $overallMean = $overallEntry > 0 ? ($overallPctSum / $overallEntry) : 0.0;

        return [
            'papers' => $papers,
            'schools' => array_merge($rankedSchools, $unrankedSchools),
            'overall' => [
                'entry' => $overallEntry,
                'mean_score' => number_format($overallMean, 4, '.', ''),
            ],
            'students' => $filteredStudents,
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
