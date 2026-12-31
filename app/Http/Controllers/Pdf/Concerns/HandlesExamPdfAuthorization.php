<?php

namespace App\Http\Controllers\Pdf\Concerns;

use App\Models\Exam;
use App\Models\PdfReportGeneration;
use App\Models\School;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

trait HandlesExamPdfAuthorization
{
    protected function resolveAuthorizedPublishedExamForPdf(Request $request, $id, $slug): Exam
    {
        $exam = Exam::where('id', $id)
            ->where('slug', $slug)
            ->with(['academicYear:id,name', 'form:id,name', 'subject:id,name', 'gradingSystem:id,name'])
            ->firstOrFail();

        /** @var User $user */
        $user = $request->user();

        abort_unless($user && ($user->isSuperAdmin() || $exam->hasSchoolId($user->school_id)), 403);

        if ($exam->status !== 'published') {
            abort(423, 'Examination results are still being processed.');
        }

        if ($user->isTeacher() && $exam->results_visibility === 'admins_only') {
            abort(423, 'Examination results are not yet visible to teachers.');
        }

        return $exam;
    }

    /**
     * Resolve the authenticated user's own school (never from request parameters).
     */
    protected function resolveAuthenticatedUserSchool(User $user, Exam $exam, bool $required = true): ?School
    {
        $school = $user->school_id
            ? $user->school()->with('county:id,name')->first()
            : null;

        if (! $school) {
            if ($required) {
                abort(422, 'Your account is not associated with any school.');
            }

            return null;
        }

        if (! $exam->hasSchoolId($school->id)) {
            if ($required) {
                abort($user->isSuperAdmin() ? 422 : 403, 'Your assigned school is not participating in this examination.');
            }

            return null;
        }

        return $school;
    }

    protected function generationPayload(Exam $exam, PdfReportGeneration $generation): JsonResponse
    {
        $isCompleted = $generation->status === PdfReportGeneration::STATUS_COMPLETED && ! $generation->isExpired();

        return response()->json([
            'id' => $generation->id,
            'report_type' => $generation->report_type,
            'snapshot_version' => $generation->snapshot_version,
            'status' => $generation->status,
            'progress' => (int) $generation->progress,
            'stage' => $generation->stage ?? 'Preparing...',
            'file_name' => $generation->file_name,
            'file_size' => $generation->file_size,
            'page_count' => $generation->page_count,
            'error_message' => $generation->status === PdfReportGeneration::STATUS_FAILED
                ? ($generation->error_message ?: 'Report generation failed. Please try again.')
                : null,
            'expires_at' => $generation->expires_at?->toIso8601String(),
            'status_url' => route('exams.results.pdf.status', [
                'id' => $exam->id,
                'slug' => $exam->slug,
                'generation' => $generation->id,
            ]),
            'download_url' => $isCompleted
                ? route('exams.results.pdf.download', [
                    'id' => $exam->id,
                    'slug' => $exam->slug,
                    'generation' => $generation->id,
                    'token' => $generation->download_token,
                ])
                : null,
            'retry_url' => $generation->status === PdfReportGeneration::STATUS_FAILED
                ? route('exams.results.pdf.retry', [
                    'id' => $exam->id,
                    'slug' => $exam->slug,
                    'generation' => $generation->id,
                ])
                : null,
        ]);
    }
}
