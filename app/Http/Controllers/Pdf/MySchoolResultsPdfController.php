<?php

namespace App\Http\Controllers\Pdf;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Pdf\Concerns\HandlesExamPdfAuthorization;
use App\Models\PdfReportGeneration;
use App\Services\Pdf\PdfReportGenerationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MySchoolResultsPdfController extends Controller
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
        // Strictly derived from authenticated user's school relationship (never request params)
        $school = $this->resolveAuthenticatedUserSchool($user, $exam, required: true);

        $generation = $this->generationService->initiate(
            exam: $exam,
            user: $user,
            reportType: PdfReportGeneration::TYPE_MY_SCHOOL,
            schoolId: $school->id,
            schoolSlug: $school->slug,
        );

        return $this->generationPayload($exam, $generation);
    }
}
