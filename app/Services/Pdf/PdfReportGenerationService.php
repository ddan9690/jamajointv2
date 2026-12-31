<?php

namespace App\Services\Pdf;

use App\Jobs\GenerateExamPdfReportJob;
use App\Models\Exam;
use App\Models\ExamResultSnapshot;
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
     * Find an existing valid completed report or in-flight generation matching
     * exam, user, school, report type, and snapshot version (prevents duplicate jobs).
     */
    public function findReusableOrInFlight(
        Exam $exam,
        User $user,
        string $reportType,
        ?int $schoolId,
        int $snapshotVersion,
    ): ?PdfReportGeneration {
        $baseQuery = PdfReportGeneration::query()
            ->where('exam_id', $exam->id)
            ->where('user_id', $user->id)
            ->where('report_type', $reportType)
            ->where('snapshot_version', $snapshotVersion)
            ->when(
                $schoolId === null,
                fn ($q) => $q->whereNull('school_id'),
                fn ($q) => $q->where('school_id', $schoolId),
            )
            ->latest('created_at');

        // 1. Check in-flight jobs updated recently (avoid stuck jobs blocking forever)
        $inFlight = (clone $baseQuery)
            ->whereIn('status', [PdfReportGeneration::STATUS_PENDING, PdfReportGeneration::STATUS_PROCESSING])
            ->where('updated_at', '>=', now()->subMinutes(20))
            ->first();

        if ($inFlight) {
            return $inFlight;
        }

        // 2. Check non-expired completed report whose file still exists on disk
        $completed = (clone $baseQuery)
            ->where('status', PdfReportGeneration::STATUS_COMPLETED)
            ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))
            ->first();

        if ($completed && $completed->file_path && $this->storage->exists($completed->file_path)) {
            return $completed;
        }

        return null;
    }

    /**
     * Reuse or create a PDF generation record, running immediately for small fast reports
     * or dispatching to the background queue for large/combined reports.
     */
    public function initiate(
        Exam $exam,
        User $user,
        string $reportType,
        ?int $schoolId = null,
        ?string $schoolSlug = null,
        bool $forceNew = false,
    ): PdfReportGeneration {
        $snapshot = $this->dataService->getActiveSnapshotMeta($exam);
        $version = (int) $snapshot->version;

        $lockKey = "pdf_gen:{$exam->id}:{$user->id}:{$reportType}:" . ($schoolId ?? 'none') . ":v{$version}";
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
                $existing = $this->findReusableOrInFlight($exam, $user, $reportType, $schoolId, $version);
                if ($existing) {
                    return $existing;
                }
            }

            $fileName = $this->storage->buildDownloadFilename($exam->slug, $reportType, $version, $schoolSlug);

            $generation = PdfReportGeneration::create([
                'exam_id' => $exam->id,
                'user_id' => $user->id,
                'school_id' => $schoolId,
                'snapshot_version' => $version,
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

        if ($this->shouldQueue($reportType, $snapshot, $schoolId)) {
            GenerateExamPdfReportJob::dispatch($generation->id);
            return $generation->fresh();
        }

        // Small reports generate synchronously so download begins immediately
        return $this->generate($generation);
    }

    public function shouldQueue(string $reportType, ExamResultSnapshot $snapshot, ?int $schoolId): bool
    {
        if ($reportType === PdfReportGeneration::TYPE_ALL_REPORTS) {
            return true;
        }

        if ($reportType === PdfReportGeneration::TYPE_OVERALL_STUDENTS) {
            return (int) $snapshot->total_students_count > self::SYNC_STUDENT_THRESHOLD;
        }

        if ($reportType === PdfReportGeneration::TYPE_MY_SCHOOL && $schoolId !== null) {
            return (int) $snapshot->total_students_count > 1000;
        }

        return false;
    }

    /**
     * Execute PDF generation and update real stage-driven progress on the tracking record.
     */
    public function generate(PdfReportGeneration $generation): PdfReportGeneration
    {
        $tempFiles = [];

        try {
            $this->updateProgress($generation, PdfReportGeneration::STATUS_PROCESSING, 5, 'Preparing examination data...');

            $exam = Exam::with(['academicYear:id,name', 'form:id,name', 'subject:id,name', 'gradingSystem:id,name'])
                ->findOrFail($generation->exam_id);

            $school = $generation->school_id
                ? School::find($generation->school_id)
                : null;

            $this->updateProgress($generation, PdfReportGeneration::STATUS_PROCESSING, 12, 'Retrieving analysis snapshot...');
            $snapshot = $this->dataService->getActiveSnapshotMeta($exam);

            $relativeOutput = $this->storage->makeRelativeOutputPath(
                $generation->report_type,
                $exam->id,
                (int) $snapshot->version,
                $generation->id,
            );
            $this->storage->ensureDirectories();
            $absoluteOutput = $this->storage->absolutePath($relativeOutput);

            $tempFiles = match ($generation->report_type) {
                PdfReportGeneration::TYPE_SCHOOL_RANKING => $this->buildSchoolRankingParts($generation, $exam, $snapshot),
                PdfReportGeneration::TYPE_MY_SCHOOL => $this->buildMySchoolParts($generation, $exam, $school, $snapshot, 20, 82),
                PdfReportGeneration::TYPE_OVERALL_STUDENTS => $this->buildOverallStudentParts($generation, $exam, $snapshot, 20, 82),
                PdfReportGeneration::TYPE_TOP_STUDENTS => $this->buildTopStudentsParts($generation, $exam, $snapshot),
                PdfReportGeneration::TYPE_ALL_REPORTS => $this->buildAllReportsParts($generation, $exam, $school, $snapshot),
                default => throw new \InvalidArgumentException("Unsupported report type: {$generation->report_type}"),
            };

            $this->updateProgress($generation, PdfReportGeneration::STATUS_PROCESSING, 88, 'Merging sections and numbering pages...');

            $headerSample = $this->branding->buildHeaderContext($exam, '', (int) $snapshot->version);
            $footerLeft = trim($headerSample['exam_name_raw'] . ($headerSample['subtitle'] ? '  |  ' . $headerSample['subtitle'] : ''));

            $pageCount = $this->assembler->mergeAndNumber($tempFiles, $absoluteOutput, $footerLeft);

            $this->updateProgress($generation, PdfReportGeneration::STATUS_PROCESSING, 96, 'Finalising document...');

            $fileSize = @filesize($absoluteOutput) ?: 0;

            $generation->update([
                'status' => PdfReportGeneration::STATUS_COMPLETED,
                'progress' => 100,
                'stage' => 'Ready for download',
                'snapshot_version' => (int) $snapshot->version,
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
     * @return array<int, string>
     */
    private function buildSchoolRankingParts(
        PdfReportGeneration $generation,
        Exam $exam,
        ExamResultSnapshot $snapshot,
    ): array {
        $this->updateProgress($generation, PdfReportGeneration::STATUS_PROCESSING, 35, 'Building School Ranking table...');
        $ranking = $this->dataService->getSchoolRanking($exam, $snapshot);
        $header = $this->branding->buildHeaderContext($exam, 'SCHOOL RANKING REPORT', (int) $ranking['version']);
        $orientation = $ranking['recommended_orientation'] ?? 'landscape';

        $this->updateProgress($generation, PdfReportGeneration::STATUS_PROCESSING, 65, 'Rendering School Ranking PDF...');
        $part = $this->assembler->renderViewToTemp('pdf.school-ranking', [
            'header' => $header,
            'ranking' => $ranking,
        ], $orientation);

        return [$part];
    }

    /**
     * @return array<int, string>
     */
    private function buildMySchoolParts(
        PdfReportGeneration $generation,
        Exam $exam,
        ?School $school,
        ExamResultSnapshot $snapshot,
        int $progressStart,
        int $progressEnd,
    ): array {
        if (! $school) {
            throw new \RuntimeException('No valid school is associated with your account.');
        }

        $this->updateProgress($generation, PdfReportGeneration::STATUS_PROCESSING, $progressStart, "Preparing {$school->name} summary...");
        $meta = $this->dataService->getMySchoolMeta($exam, $school->id, $snapshot);
        $version = (int) $meta['version'];
        $papers = $meta['papers'] ?? [];
        $parts = [];

        // Part A: School Performance Summary + Performance by Paper + Compact Stream Analysis (Portrait)
        $header = $this->branding->buildHeaderContext($exam, 'MY SCHOOL RESULTS', $version, $school->name);
        $parts[] = $this->assembler->renderViewToTemp('pdf.my-school-summary', [
            'header' => $header,
            'school' => $school,
            'overview' => $meta['overview'],
            'papers' => $papers,
            'streamAnalysis' => $meta['stream_analysis'],
        ], 'portrait');

        // Part B: Detailed Stream Analysis (Landscape when > 8 grade columns)
        $gradeCount = count($meta['stream_analysis']['grades'] ?? []);
        $detailOrientation = $gradeCount > 8 ? 'landscape' : 'portrait';
        $parts[] = $this->assembler->renderViewToTemp('pdf.my-school-streams-detailed', [
            'header' => $header,
            'school' => $school,
            'streamAnalysis' => $meta['stream_analysis'],
        ], $detailOrientation);

        // Part C: Complete Student Merit List in Landscape chunks (global positions preserved!)
        $midProgress = $progressStart + (int) (($progressEnd - $progressStart) * 0.35);
        $this->updateProgress($generation, PdfReportGeneration::STATUS_PROCESSING, $midProgress, "Rendering {$school->name} merit list...");

        $meritSnapshotId = $this->resolveSnapshotIdForVersion($exam->id, $version, $snapshot->id);
        $this->dataService->chunkMySchoolMeritList(
            $meritSnapshotId,
            $school->id,
            self::CHUNK_SIZE_SCHOOL,
            function (array $rows, int $chunkIndex, int $totalChunks) use (
                $generation,
                $header,
                $school,
                $papers,
                &$parts,
                $midProgress,
                $progressEnd
            ) {
                $pct = $midProgress + (int) (($progressEnd - $midProgress) * ($chunkIndex / max(1, $totalChunks)));
                $this->updateProgress(
                    $generation,
                    PdfReportGeneration::STATUS_PROCESSING,
                    $pct,
                    "Rendering {$school->name} merit list (part {$chunkIndex} of {$totalChunks})..."
                );

                $parts[] = $this->assembler->renderViewToTemp('pdf.my-school-merit-list', [
                    'header' => $header,
                    'school' => $school,
                    'papers' => $papers,
                    'rows' => $rows,
                    'showSectionHeader' => $chunkIndex === 1,
                ], 'landscape');
            }
        );

        return $parts;
    }

    /**
     * @return array<int, string>
     */
    private function buildOverallStudentParts(
        PdfReportGeneration $generation,
        Exam $exam,
        ExamResultSnapshot $snapshot,
        int $progressStart,
        int $progressEnd,
    ): array {
        // Ensure materialized student rows exist before chunking
        $metaPayload = $this->dataService->getTopStudents($exam, $snapshot);
        $version = (int) $metaPayload['version'];
        $freshSnapshot = ExamResultSnapshot::where('exam_id', $exam->id)
            ->where('version', $version)
            ->first(['id', 'version', 'total_students_count', 'paper_performance']) ?? $snapshot;

        $totalEligible = (int) $freshSnapshot->total_students_count;
        $papers = $this->dataService->getOrderedPapers($freshSnapshot);
        $header = $this->branding->buildHeaderContext($exam, 'OVERALL STUDENT RANKING', $version);
        $parts = [];

        if ($totalEligible === 0) {
            $parts[] = $this->assembler->renderViewToTemp('pdf.overall-student-ranking', [
                'header' => $header,
                'papers' => $papers,
                'rows' => [],
                'showHeader' => true,
            ], 'landscape');

            return $parts;
        }

        $this->dataService->chunkOverallStudents(
            $freshSnapshot->id,
            $totalEligible,
            self::CHUNK_SIZE_OVERALL,
            function (array $rows, int $chunkIndex, int $totalChunks) use (
                $generation,
                $header,
                $papers,
                &$parts,
                $progressStart,
                $progressEnd
            ) {
                $pct = $progressStart + (int) (($progressEnd - $progressStart) * ($chunkIndex / max(1, $totalChunks)));
                $this->updateProgress(
                    $generation,
                    PdfReportGeneration::STATUS_PROCESSING,
                    $pct,
                    "Building Overall Student Ranking (batch {$chunkIndex} of {$totalChunks})..."
                );

                // Landscape orientation is MANDATORY for Overall Student Ranking
                $parts[] = $this->assembler->renderViewToTemp('pdf.overall-student-ranking', [
                    'header' => $header,
                    'papers' => $papers,
                    'rows' => $rows,
                    'showHeader' => $chunkIndex === 1,
                ], 'landscape');
            }
        );

        return $parts;
    }

    /**
     * @return array<int, string>
     */
    private function buildTopStudentsParts(
        PdfReportGeneration $generation,
        Exam $exam,
        ExamResultSnapshot $snapshot,
        int $progress = 45,
    ): array {
        $this->updateProgress($generation, PdfReportGeneration::STATUS_PROCESSING, $progress, 'Preparing Top Students report...');
        $topStudents = $this->dataService->getTopStudents($exam, $snapshot);
        $header = $this->branding->buildHeaderContext($exam, 'TOP STUDENTS REPORT', (int) $topStudents['version']);

        $this->updateProgress($generation, PdfReportGeneration::STATUS_PROCESSING, min(85, $progress + 20), 'Rendering Top Students PDF...');
        $part = $this->assembler->renderViewToTemp('pdf.top-students', [
            'header' => $header,
            'topStudents' => $topStudents,
        ], 'landscape');

        return [$part];
    }

    /**
     * Combined single PDF containing all four reports in exact required order:
     * 1. School Ranking -> 2. My School Results -> 3. Overall Student Ranking -> 4. Top Students
     *
     * @return array<int, string>
     */
    private function buildAllReportsParts(
        PdfReportGeneration $generation,
        Exam $exam,
        ?School $school,
        ExamResultSnapshot $snapshot,
    ): array {
        $parts = [];

        // Warm & align snapshot version once so all four reports reconcile identically
        $schoolRanking = $this->dataService->getSchoolRanking($exam, $snapshot);
        $snapshot = $this->dataService->getActiveSnapshotMeta($exam);
        $version = (int) $schoolRanking['version'];
        if ((int) $snapshot->version !== $version) {
            $snapshot = ExamResultSnapshot::where('exam_id', $exam->id)
                ->where('version', $version)
                ->first() ?? $snapshot;
        }

        // Report 1: School Ranking (15% -> 25%)
        $this->updateProgress($generation, PdfReportGeneration::STATUS_PROCESSING, 18, 'Building Report 1 of 4: School Ranking...');
        $parts = array_merge($parts, $this->buildSchoolRankingParts($generation, $exam, $snapshot));

        // Report 2: My School Results (25% -> 46%) — only if user has valid school participating in this exam
        if ($school && $exam->hasSchoolId($school->id)) {
            $this->updateProgress($generation, PdfReportGeneration::STATUS_PROCESSING, 26, 'Building Report 2 of 4: My School Results...');
            $parts = array_merge($parts, $this->buildMySchoolParts($generation, $exam, $school, $snapshot, 26, 46));
            $snapshot = $this->dataService->getActiveSnapshotMeta($exam);
        }

        // Report 3: Overall Student Ranking (46% -> 76%) — Landscape mandatory
        $this->updateProgress($generation, PdfReportGeneration::STATUS_PROCESSING, 47, 'Building Report 3 of 4: Overall Student Ranking...');
        $parts = array_merge($parts, $this->buildOverallStudentParts($generation, $exam, $snapshot, 47, 76));

        // Report 4: Top Students (76% -> 86%)
        $this->updateProgress($generation, PdfReportGeneration::STATUS_PROCESSING, 78, 'Building Report 4 of 4: Top Students...');
        $parts = array_merge($parts, $this->buildTopStudentsParts($generation, $exam, $snapshot, 78));

        return $parts;
    }

    private function resolveSnapshotIdForVersion(int $examId, int $version, int $fallbackId): int
    {
        return (int) (ExamResultSnapshot::where('exam_id', $examId)
            ->where('version', $version)
            ->value('id') ?? $fallbackId);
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
