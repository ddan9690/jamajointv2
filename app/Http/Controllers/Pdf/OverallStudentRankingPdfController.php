<?php

namespace App\Http\Controllers\Pdf;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Pdf\Concerns\HandlesExamPdfAuthorization;
use App\Models\PdfReportGeneration;
use App\Services\Pdf\PdfReportGenerationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class OverallStudentRankingPdfController extends Controller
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

        $generation = $this->generationService->initiate(
            exam: $exam,
            user: $user,
            reportType: PdfReportGeneration::TYPE_OVERALL_STUDENTS,
        );

        return $this->generationPayload($exam, $generation);
    }
}
