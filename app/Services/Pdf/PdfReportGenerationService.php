<?php

namespace App\Services\Pdf;

use App\Jobs\GenerateExamPdfReportJob;
use App\Models\Exam;
use App\Models\PdfReportGeneration;
use App\Models\School;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Throwable;

class PdfReportGenerationService
{
    public const CHUNK_SIZE_OVERALL = 400;
    public const CHUNK_SIZE_SCHOOL = 400;
    public const SYNC_STUDENT_THRESHOLD = 250;

    public function __construct(
        protected PdfBrandingService $branding,
        protected PdfReportDataService $dataService,
        protected PdfDocumentAssembler $assembler,
        protected PdfReportStorageService $storage,
    ) {
    }

    /**
     * Find an active in-flight generation matching this user/exam/report/school
     * to prevent duplicate concurrent jobs without serving stale data.
     */
    public function findInFlight(
        Exam $exam,
        User $user,
        string $reportType,
        ?int $schoolId,
    ): ?PdfReportGeneration {
        return PdfReportGeneration::query()
            ->where('exam_id', $exam->id)
            ->where('user_id', $user->id)
            ->where('report_type', $reportType)
            ->when(
                $schoolId === null,
                fn ($q) => $q->whereNull('school_id'),
                fn ($q) => $q->where('school_id', $schoolId),
            )
            ->whereIn('status', [PdfReportGeneration::STATUS_PENDING, PdfReportGeneration::STATUS_PROCESSING])
            ->where('updated_at', '>=', now()->subMinutes(20))
            ->latest('created_at')
            ->first();
    }

    /**
     * Create a fresh live PDF generation (always reflects current DB marks/records).
     * Reuses only an active in-flight generation to prevent duplicate concurrent requests.
     */
    public function initiate(
        Exam $exam,
        User $user,
        string $reportType,
        ?int $schoolId = null,
        ?string $schoolSlug = null,
        bool $forceNew = false,
    ): PdfReportGeneration {
        $lockKey = "pdf_gen:{$exam->id}:{$user->id}:{$reportType}:" . ($schoolId ?? 'none');
        $lock = null;
        $locked = false;

        try {
            $lock = Cache::store(config('cache.default'))->lock($lockKey, 15);
            $locked = $lock->block(5);
        } catch (Throwable) {
            $lock = null;
        }

        try {
            if (! $forceNew) {
                $inFlight = $this->findInFlight($exam, $user, $reportType, $schoolId);
                if ($inFlight) {
                    return $inFlight;
                }
            }

            $fileName = $this->storage->buildDownloadFilename($exam->slug, $reportType, 1, $schoolSlug);
            $fileName = preg_replace('/-v\d+\.pdf$/i', '.pdf', $fileName) ?? $fileName;

            $generation = PdfReportGeneration::create([
                'exam_id' => $exam->id,
                'user_id' => $user->id,
                'school_id' => $schoolId,
                'snapshot_version' => 0,
                'report_type' => $reportType,
                'status' => PdfReportGeneration::STATUS_PENDING,
                'progress' => 2,
                'stage' => 'Preparing examination data...',
                'file_name' => $fileName,
                'download_token' => Str::random(48),
            ]);
        } finally {
            if ($lock !== null && $locked) {
                try {
                    $lock->release();
                } catch (Throwable) {
                }
            }
        }

        if ($this->shouldQueue($reportType, $exam)) {
            GenerateExamPdfReportJob::dispatch($generation->id);
            return $generation->fresh();
        }

        return $this->generate($generation);
    }

    public function shouldQueue(string $reportType, Exam $exam): bool
    {
        if ($reportType === PdfReportGeneration::TYPE_ALL_REPORTS) {
            return true;
        }

        if ($reportType === PdfReportGeneration::TYPE_OVERALL_STUDENTS) {
            return $exam->marks()->distinct('student_id')->count('student_id') > self::SYNC_STUDENT_THRESHOLD;
        }

        if ($reportType === PdfReportGeneration::TYPE_MY_SCHOOL) {
            return $exam->marks()->distinct('student_id')->count('student_id') > 1000;
        }

        return false;
    }

    /**
     * Execute live PDF generation (zero snapshot or grading-system dependency).
     */
    public function generate(PdfReportGeneration $generation): PdfReportGeneration
    {
        $tempFiles = [];

        try {
            $this->updateProgress($generation, PdfReportGeneration::STATUS_PROCESSING, 5, 'Preparing examination data...');

            $exam = Exam::with(['academicYear:id,name', 'form:id,name', 'subject:id,name'])
                ->findOrFail($generation->exam_id);

            $school = $generation->school_id
                ? School::find($generation->school_id)
                : null;

            $this->updateProgress($generation, PdfReportGeneration::STATUS_PROCESSING, 15, 'Loading live examination results...');

            $liveData = match ($generation->report_type) {
                PdfReportGeneration::TYPE_MY_SCHOOL => $this->dataService->computeLiveExamData($exam, $school?->id),
                default => $this->dataService->computeLiveExamData($exam),
            };

            $relativeOutput = $this->storage->makeRelativeOutputPath(
                $generation->report_type,
                $exam->id,
                0,
                $generation->id,
            );
            $this->storage->ensureDirectories();
            $absoluteOutput = $this->storage->absolutePath($relativeOutput);

            $tempFiles = match ($generation->report_type) {
                PdfReportGeneration::TYPE_SCHOOL_RANKING => $this->buildSchoolRankingParts($generation, $exam, $liveData),
                PdfReportGeneration::TYPE_MY_SCHOOL => $this->buildMySchoolParts($generation, $exam, $school, $liveData, 25, 82),
                PdfReportGeneration::TYPE_OVERALL_STUDENTS => $this->buildOverallStudentParts($generation, $exam, $liveData, 25, 82),
                PdfReportGeneration::TYPE_TOP_STUDENTS => $this->buildTopStudentsParts($generation, $exam, $liveData),
                PdfReportGeneration::TYPE_ALL_REPORTS => $this->buildAllReportsParts($generation, $exam, $school, $liveData),
                default => throw new \InvalidArgumentException("Unsupported report type: {$generation->report_type}"),
            };

            unset($liveData);

            $this->updateProgress($generation, PdfReportGeneration::STATUS_PROCESSING, 88, 'Merging sections and numbering pages...');

            $headerSample = $this->branding->buildHeaderContext($exam, '');
            $footerLeft = trim($headerSample['exam_name_raw'] . ($headerSample['subtitle'] ? '  |  ' . $headerSample['subtitle'] : ''));

            $pageCount = $this->assembler->mergeAndNumber($tempFiles, $absoluteOutput, $footerLeft);

            $this->updateProgress($generation, PdfReportGeneration::STATUS_PROCESSING, 96, 'Finalising document...');

            $fileSize = @filesize($absoluteOutput) ?: 0;

            $generation->update([
                'status' => PdfReportGeneration::STATUS_COMPLETED,
                'progress' => 100,
                'stage' => 'Ready for download',
                'file_path' => $relativeOutput,
                'file_size' => $fileSize,
                'page_count' => $pageCount,
                'error_message' => null,
                'completed_at' => now(),
                'expires_at' => now()->addHours(PdfReportStorageService::DEFAULT_TTL_HOURS),
            ]);

            return $generation->fresh();
        } catch (Throwable $e) {
            if ($generation->file_path) {
                $this->storage->deleteFile($generation->file_path);
            }

            $generation->update([
                'status' => PdfReportGeneration::STATUS_FAILED,
                'stage' => 'Generation failed',
                'error_message' => $e->getMessage(),
                'file_path' => null,
            ]);

            throw $e;
        } finally {
            $this->storage->deleteTempFiles($tempFiles);
        }
    }

    /**
     * Report 1: School Ranking — Portrait (compact 4-column table: Pos, School, Entry, Mean Score).
     *
     * @return array<int, string>
     */
    private function buildSchoolRankingParts(
        PdfReportGeneration $generation,
        Exam $exam,
        array $liveData,
    ): array {
        $this->updateProgress($generation, PdfReportGeneration::STATUS_PROCESSING, 45, 'Rendering School Ranking PDF...');
        $header = $this->branding->buildHeaderContext($exam, 'SCHOOL RANKING REPORT');

        return [
            $this->assembler->renderViewToTemp('pdf.school-ranking', [
                'header' => $header,
                'schools' => $liveData['schools'] ?? [],
                'overall' => $liveData['overall'] ?? ['entry' => 0, 'mean_score' => '0.0000'],
                'showGeneratedDate' => true,
            ], 'portrait'),
        ];
    }

    /**
     * Report 2: My School Results
     * - Summary + Performance by Paper + Stream Analysis: Portrait
     * - Student Merit List: Landscape (with dynamic raw paper columns + global position)
     *
     * @return array<int, string>
     */
    private function buildMySchoolParts(
        PdfReportGeneration $generation,
        Exam $exam,
        ?School $school,
        array $liveData,
        int $progressStart,
        int $progressEnd,
    ): array {
        if (! $school) {
            throw new \RuntimeException('No valid school is associated with your account.');
        }

        $schoolRow = null;
        foreach ($liveData['schools'] ?? [] as $row) {
            if ((int) $row['school_id'] === (int) $school->id) {
                $schoolRow = $row;
                break;
            }
        }

        $overview = [
            'entry' => (int) ($schoolRow['entry'] ?? 0),
            'mean_score' => (string) ($schoolRow['mean_score'] ?? '0.0000'),
        ];
        $papers = $schoolRow['papers'] ?? $liveData['papers'] ?? [];
        $streams = $schoolRow['streams'] ?? [];

        $schoolStudents = array_values(array_filter(
            $liveData['students'] ?? [],
            static fn (array $s) => (int) $s['school_id'] === (int) $school->id
        ));

        foreach ($schoolStudents as $i => &$st) {
            $st['row_num'] = $i + 1;
        }
        unset($st);

        $header = $this->branding->buildHeaderContext($exam, 'MY SCHOOL RESULTS', $school->name);
        $parts = [];

        $this->updateProgress($generation, PdfReportGeneration::STATUS_PROCESSING, $progressStart, "Rendering {$school->name} summary...");
        $parts[] = $this->assembler->renderViewToTemp('pdf.my-school-summary', [
            'header' => $header,
            'school' => $school,
            'overview' => $overview,
            'papers' => $papers,
            'streams' => $streams,
            'overall' => $overview,
            'showGeneratedDate' => empty($schoolStudents),
        ], 'portrait');

        $chunks = empty($schoolStudents) ? [[]] : array_chunk($schoolStudents, self::CHUNK_SIZE_SCHOOL);
        $totalChunks = count($chunks);

        foreach ($chunks as $idx => $chunkRows) {
            $chunkNum = $idx + 1;
            $pct = $progressStart + (int) (($progressEnd - $progressStart) * ($chunkNum / max(1, $totalChunks)));
            $this->updateProgress($generation, PdfReportGeneration::STATUS_PROCESSING, $pct, "Rendering {$school->name} merit list (part {$chunkNum} of {$totalChunks})...");

            $parts[] = $this->assembler->renderViewToTemp('pdf.my-school-merit-list', [
                'header' => $header,
                'school' => $school,
                'papers' => $liveData['papers'] ?? [],
                'rows' => $chunkRows,
                'showSectionHeader' => $chunkNum === 1,
                'showGeneratedDate' => $chunkNum === $totalChunks && ! empty($schoolStudents),
            ], 'landscape');
        }

        return $parts;
    }

    /**
     * Report 3: Overall Student Ranking — Landscape mandatory (wide multi-paper table).
     *
     * @return array<int, string>
     */
    private function buildOverallStudentParts(
        PdfReportGeneration $generation,
        Exam $exam,
        array $liveData,
        int $progressStart,
        int $progressEnd,
    ): array {
        $header = $this->branding->buildHeaderContext($exam, 'OVERALL STUDENT RANKING');
        $papers = $liveData['papers'] ?? [];
        $students = $liveData['students'] ?? [];
        $parts = [];

        if (empty($students)) {
            return [
                $this->assembler->renderViewToTemp('pdf.overall-student-ranking', [
                    'header' => $header,
                    'papers' => $papers,
                    'rows' => [],
                    'showHeader' => true,
                    'showGeneratedDate' => true,
                ], 'landscape'),
            ];
        }

        $chunks = array_chunk($students, self::CHUNK_SIZE_OVERALL);
        $totalChunks = count($chunks);

        foreach ($chunks as $idx => $chunkRows) {
            $chunkNum = $idx + 1;
            $pct = $progressStart + (int) (($progressEnd - $progressStart) * ($chunkNum / max(1, $totalChunks)));
            $this->updateProgress(
                $generation,
                PdfReportGeneration::STATUS_PROCESSING,
                $pct,
                "Building Overall Student Ranking (batch {$chunkNum} of {$totalChunks})..."
            );

            $parts[] = $this->assembler->renderViewToTemp('pdf.overall-student-ranking', [
                'header' => $header,
                'papers' => $papers,
                'rows' => $chunkRows,
                'showHeader' => $chunkNum === 1,
                'showGeneratedDate' => $chunkNum === $totalChunks,
            ], 'landscape');
        }

        return $parts;
    }

    /**
     * Report 4: Top Students — Landscape (Top 50 Overall, Top 20 Male, Top 20 Female incl. cutoff ties).
     *
     * @return array<int, string>
     */
    private function buildTopStudentsParts(
        PdfReportGeneration $generation,
        Exam $exam,
        array $liveData,
        int $progress = 55,
    ): array {
        $this->updateProgress($generation, PdfReportGeneration::STATUS_PROCESSING, $progress, 'Rendering Top Students PDF...');
        $topStudents = $this->dataService->extractTopStudents(
            $liveData['students'] ?? [],
            $liveData['papers'] ?? [],
        );
        $header = $this->branding->buildHeaderContext($exam, 'TOP STUDENTS REPORT');

        return [
            $this->assembler->renderViewToTemp('pdf.top-students', [
                'header' => $header,
                'topStudents' => $topStudents,
                'showGeneratedDate' => true,
            ], 'landscape'),
        ];
    }

    /**
     * Combined PDF backend helper retained for programmatic callers (removed from dropdown UI).
     *
     * @return array<int, string>
     */
    private function buildAllReportsParts(
        PdfReportGeneration $generation,
        Exam $exam,
        ?School $school,
        array $liveData,
    ): array {
        $parts = [];

        $this->updateProgress($generation, PdfReportGeneration::STATUS_PROCESSING, 20, 'Building Report 1 of 4: School Ranking...');
        $parts = array_merge($parts, $this->buildSchoolRankingParts($generation, $exam, $liveData));

        if ($school && $exam->hasSchoolId($school->id)) {
            $this->updateProgress($generation, PdfReportGeneration::STATUS_PROCESSING, 30, 'Building Report 2 of 4: My School Results...');
            $parts = array_merge($parts, $this->buildMySchoolParts($generation, $exam, $school, $liveData, 30, 50));
        }

        $this->updateProgress($generation, PdfReportGeneration::STATUS_PROCESSING, 52, 'Building Report 3 of 4: Overall Student Ranking...');
        $parts = array_merge($parts, $this->buildOverallStudentParts($generation, $exam, $liveData, 52, 78));

        $this->updateProgress($generation, PdfReportGeneration::STATUS_PROCESSING, 80, 'Building Report 4 of 4: Top Students...');
        $parts = array_merge($parts, $this->buildTopStudentsParts($generation, $exam, $liveData, 80));

        return $parts;
    }

    private function updateProgress(
        PdfReportGeneration $generation,
        string $status,
        int $progress,
        string $stage,
    ): void {
        $generation->update([
            'status' => $status,
            'progress' => max(0, min(100, $progress)),
            'stage' => $stage,
        ]);
    }
}
