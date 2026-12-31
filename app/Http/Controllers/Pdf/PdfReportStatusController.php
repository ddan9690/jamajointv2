<?php

namespace App\Http\Controllers\Pdf;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Pdf\Concerns\HandlesExamPdfAuthorization;
use App\Models\PdfReportGeneration;
use App\Services\Pdf\PdfReportGenerationService;
use App\Services\Pdf\PdfReportStorageService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class PdfReportStatusController extends Controller
{
    use HandlesExamPdfAuthorization;

    public function __construct(
        protected PdfReportGenerationService $generationService,
        protected PdfReportStorageService $storage,
    ) {
    }

    public function status(Request $request, $id, $slug, PdfReportGeneration $generation): JsonResponse
    {
        $exam = $this->resolveAuthorizedPublishedExamForPdf($request, $id, $slug);
        $this->authorizeOwnership($request, $exam->id, $generation);

        return $this->generationPayload($exam, $generation);
    }

    public function download(Request $request, $id, $slug, PdfReportGeneration $generation): BinaryFileResponse
    {
        $exam = $this->resolveAuthorizedPublishedExamForPdf($request, $id, $slug);
        $this->authorizeOwnership($request, $exam->id, $generation);

        $token = (string) $request->query('token', '');
        abort_unless($token !== '' && hash_equals($generation->download_token, $token), 403, 'Invalid download token.');

        abort_if($generation->status !== PdfReportGeneration::STATUS_COMPLETED, 409, 'Report is not ready for download yet.');
        abort_if($generation->isExpired(), 410, 'This report download link has expired. Please generate a new report.');
        abort_unless($generation->file_path && $this->storage->exists($generation->file_path), 404, 'Generated report file could not be found.');

        $absolutePath = $this->storage->absolutePath($generation->file_path);
        $downloadName = $generation->file_name ?: 'exam-results-report.pdf';

        return response()->download($absolutePath, $downloadName, [
            'Content-Type' => 'application/pdf',
            'Cache-Control' => 'private, no-store, max-age=0',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function retry(Request $request, $id, $slug, PdfReportGeneration $generation): JsonResponse
    {
        $exam = $this->resolveAuthorizedPublishedExamForPdf($request, $id, $slug);
        $this->authorizeOwnership($request, $exam->id, $generation);

        $school = $generation->school_id
            ? $this->resolveAuthenticatedUserSchool($request->user(), $exam, required: $generation->report_type === PdfReportGeneration::TYPE_MY_SCHOOL)
            : null;

        $newGeneration = $this->generationService->initiate(
            exam: $exam,
            user: $request->user(),
            reportType: $generation->report_type,
            schoolId: $school?->id,
            schoolSlug: $school?->slug,
            forceNew: true,
        );

        return $this->generationPayload($exam, $newGeneration);
    }

    private function authorizeOwnership(Request $request, int $examId, PdfReportGeneration $generation): void
    {
        $user = $request->user();

        abort_unless(
            $user
            && (int) $generation->exam_id === $examId
            && (int) $generation->user_id === (int) $user->id,
            403,
            'You are not authorised to access this generated report.'
        );

        if ($generation->school_id !== null && $user->school_id !== null) {
            abort_unless((int) $generation->school_id === (int) $user->school_id, 403);
        }
    }
}
