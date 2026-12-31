<?php

namespace App\Http\Controllers\Pdf;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Pdf\Concerns\HandlesExamPdfAuthorization;
use App\Models\PdfReportGeneration;
use App\Services\Pdf\PdfReportGenerationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Generates ONE single combined PDF containing all four reports in order:
 * 1. School Ranking -> 2. My School Results -> 3. Overall Student Ranking -> 4. Top Students
 */
class AllReportsPdfController extends Controller
{
    use HandlesExamPdfAuthorization;

    public function __construct(
        protected PdfReportGenerationService $generationService,
    ) {
    }

    public function __invoke(Request $request, $id, $slug): JsonResponse
    {
        $exam = $this->resolveAuthorizedPublishedExamForPdf($request, $id, $slug);
        $user = $request->user();

        // Include My School Results strictly for the authenticated user's own participating school.
        // Super admins without a participating school still receive reports 1, 3, and 4 cleanly.
        $school = $this->resolveAuthenticatedUserSchool($user, $exam, required: ! $user->isSuperAdmin());

        $generation = $this->generationService->initiate(
            exam: $exam,
            user: $user,
            reportType: PdfReportGeneration::TYPE_ALL_REPORTS,
            schoolId: $school?->id,
            schoolSlug: $school?->slug,
        );

        return $this->generationPayload($exam, $generation);
    }
}
