<?php

namespace App\Http\Controllers;

use App\Models\Exam;
use App\Models\School;
use App\Models\User;
use App\Services\ExamResultSnapshotService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;

class ResultsController extends Controller
{
    public function __construct(
        protected ExamResultSnapshotService $snapshotService,
    ) {
    }

    public function index(Request $request, $id, $slug)
    {
        $resolved = $this->resolveAuthorizedPublishedExam($request, $id, $slug);
        if ($resolved instanceof RedirectResponse) {
            return $resolved;
        }

        $snapshot = $this->snapshotService->getActiveSnapshot($resolved);
        $results = $this->snapshotService->toResultsPayload($snapshot);

        return view('exams.results.index', [
            'exam' => $resolved,
            'results' => $results,
            'snapshot' => $snapshot,
        ]);
    }

    public function show(Request $request, $id, $slug)
    {
        return $this->index($request, $id, $slug);
    }

    public function schoolRanking(Request $request, $id, $slug)
    {
        $resolved = $this->resolveAuthorizedPublishedExam($request, $id, $slug);
        if ($resolved instanceof RedirectResponse) {
            return $resolved;
        }

        $user = $request->user();
        $snapshot = $this->snapshotService->getActiveSnapshot($resolved);
        $ranking = $this->snapshotService->getSchoolRankingPayload($resolved, $snapshot);

        return Inertia::render('Results/SchoolRanking', [
            'exam' => $this->examData($resolved),
            'ranking' => $ranking,
            'resultsUrl' => route('exams.results.show', [$resolved->id, $resolved->slug]),
            'userSchoolId' => $user?->school_id,
            'canViewSchoolDetails' => $this->isAdminForExam($user, $resolved),
        ]);
    }

    public function schoolRankingData(Request $request, $id, $slug): JsonResponse|RedirectResponse
    {
        $resolved = $this->resolveAuthorizedPublishedExam($request, $id, $slug);
        if ($resolved instanceof RedirectResponse) {
            return $request->expectsJson()
                ? response()->json(['message' => 'Exam results are still being processed.'], 423)
                : $resolved;
        }

        $snapshot = $this->snapshotService->getActiveSnapshot($resolved);
        $ranking = $this->snapshotService->getSchoolRankingPayload($resolved, $snapshot);

        return response()->json([
            'exam' => $this->examData($resolved),
            'ranking' => $ranking,
        ]);
    }

    /** Detailed performance analysis for a single participating school (Super Admin & Exam Admin only). */
    public function schoolPerformance(Request $request, $id, $slug, School $school, string $schoolSlug)
    {
        $exam = $this->resolveSchoolPerformanceExam($request, $id, $slug, $school, $schoolSlug);
        if ($exam instanceof RedirectResponse) {
            return $exam;
        }

        $snapshot = $this->snapshotService->getActiveSnapshot($exam);
        $performance = $this->snapshotService->getSchoolPerformancePayload(
            exam: $exam,
            schoolId: $school->id,
            snapshot: $snapshot,
            page: (int) $request->integer('page', 1),
            perPage: (int) $request->integer('per_page', 50),
            search: (string) $request->input('search', ''),
        );

        return Inertia::render('Results/SchoolPerformance', [
            'exam' => $this->examData($exam),
            'school' => $this->schoolData($school),
            'performance' => $performance,
            'schoolRankingUrl' => route('exams.results.schools', [$exam->id, $exam->slug]),
            'dataUrl' => route('exams.results.schools.show.data', [$exam->id, $exam->slug, $school->id, $school->slug]),
        ]);
    }

    /** Paginated JSON endpoint for school-specific performance analysis (Super Admin & Exam Admin only). */
    public function schoolPerformanceData(Request $request, $id, $slug, School $school, string $schoolSlug): JsonResponse|RedirectResponse
    {
        $exam = $this->resolveSchoolPerformanceExam($request, $id, $slug, $school, $schoolSlug);
        if ($exam instanceof RedirectResponse) {
            return $request->expectsJson()
                ? response()->json(['message' => 'Exam results are still being processed.'], 423)
                : $exam;
        }

        $snapshot = $this->snapshotService->getActiveSnapshot($exam);
        $performance = $this->snapshotService->getSchoolPerformancePayload(
            exam: $exam,
            schoolId: $school->id,
            snapshot: $snapshot,
            page: (int) $request->integer('page', 1),
            perPage: (int) $request->integer('per_page', 50),
            search: (string) $request->input('search', ''),
        );

        return response()->json([
            'exam' => $this->examData($exam),
            'school' => $this->schoolData($school),
            'performance' => $performance,
        ]);
    }

    /** Overall Student Ranking across all participating schools (100/page server-side pagination). */
    public function studentRanking(Request $request, $id, $slug)
    {
        $exam = $this->resolveAuthorizedPublishedExam($request, $id, $slug);
        if ($exam instanceof RedirectResponse) {
            return $exam;
        }

        $snapshot = $this->snapshotService->getActiveSnapshotMeta($exam);
        $ranking = $this->snapshotService->getOverallStudentRankingPayload(
            exam: $exam,
            snapshot: $snapshot,
            page: (int) $request->integer('page', 1),
        );

        return Inertia::render('Results/StudentRanking', [
            'exam' => $this->examData($exam),
            'ranking' => $ranking,
            'resultsUrl' => route('exams.results.show', [$exam->id, $exam->slug]),
            'dataUrl' => route('exams.results.students.data', [$exam->id, $exam->slug]),
        ]);
    }

    /** Paginated JSON endpoint for Overall Student Ranking (strictly 100 rows per page). */
    public function studentRankingData(Request $request, $id, $slug): JsonResponse|RedirectResponse
    {
        $exam = $this->resolveAuthorizedPublishedExam($request, $id, $slug);
        if ($exam instanceof RedirectResponse) {
            return $request->expectsJson()
                ? response()->json(['message' => 'Exam results are still being processed.'], 423)
                : $exam;
        }

        $snapshot = $this->snapshotService->getActiveSnapshotMeta($exam);
        $ranking = $this->snapshotService->getOverallStudentRankingPayload(
            exam: $exam,
            snapshot: $snapshot,
            page: (int) $request->integer('page', 1),
        );

        return response()->json([
            'exam' => $this->examData($exam),
            'ranking' => $ranking,
        ]);
    }

    /** Top 50 Overall, Top 20 Male, and Top 20 Female students from the active snapshot. */
    public function topStudents(Request $request, $id, $slug)
    {
        $exam = $this->resolveAuthorizedPublishedExam($request, $id, $slug);
        if ($exam instanceof RedirectResponse) {
            return $exam;
        }

        $snapshot = $this->snapshotService->getActiveSnapshotMeta($exam);
        $topStudents = $this->snapshotService->getTopStudentsPayload($exam, $snapshot);

        return Inertia::render('Results/TopStudents', [
            'exam' => $this->examData($exam),
            'topStudents' => $topStudents,
            'resultsUrl' => route('exams.results.show', [$exam->id, $exam->slug]),
        ]);
    }

    /** JSON endpoint for Top Students (reuses the cached active snapshot slice). */
    public function topStudentsData(Request $request, $id, $slug): JsonResponse|RedirectResponse
    {
        $exam = $this->resolveAuthorizedPublishedExam($request, $id, $slug);
        if ($exam instanceof RedirectResponse) {
            return $request->expectsJson()
                ? response()->json(['message' => 'Exam results are still being processed.'], 423)
                : $exam;
        }

        $snapshot = $this->snapshotService->getActiveSnapshotMeta($exam);
        $topStudents = $this->snapshotService->getTopStudentsPayload($exam, $snapshot);

        return response()->json([
            'exam' => $this->examData($exam),
            'topStudents' => $topStudents,
        ]);
    }

    public function processing(Request $request, $id, $slug)
    {
        $exam = $this->findExam($id, $slug);
        $user = $request->user();

        abort_unless($user->isSuperAdmin() || $exam->hasSchoolId($user->school_id), 403);

        return Inertia::render('Exams/Processing', [
            'exam' => $this->examData($exam),
        ]);
    }

    private function resolveSchoolPerformanceExam(
        Request $request,
        $id,
        $slug,
        School $school,
        string $schoolSlug
    ): Exam|RedirectResponse {
        $exam = $this->findExam($id, $slug);
        $user = $request->user();

        // Only Super Admin and Exam Admin may access detailed school performance pages.
        abort_unless($this->isAdminForExam($user, $exam), 403);

        // Validate school slug and membership in this exam's participating schools.
        abort_unless($school->slug === $schoolSlug && $exam->hasSchoolId($school->id), 404);

        if ($exam->status !== 'published') {
            return redirect()->route('exams.processing', [$exam->id, $exam->slug]);
        }

        $school->loadMissing('county:id,name');

        return $exam;
    }

    private function resolveAuthorizedPublishedExam(Request $request, $id, $slug): Exam|RedirectResponse
    {
        $exam = $this->findExam($id, $slug);
        $user = $request->user();

        abort_unless($user->isSuperAdmin() || $exam->hasSchoolId($user->school_id), 403);

        if ($user->isTeacher() && ($exam->status !== 'published' || $exam->results_visibility === 'admins_only')) {
            return redirect()->route('exams.processing', [$exam->id, $exam->slug]);
        }

        if ($exam->status !== 'published') {
            return redirect()->route('exams.processing', [$exam->id, $exam->slug]);
        }

        return $exam;
    }

    private function isAdminForExam(?User $user, Exam $exam): bool
    {
        if (! $user) {
            return false;
        }

        if ($user->isSuperAdmin()) {
            return true;
        }

        if ($user->isExamAdmin() && $exam->hasSchoolId($user->school_id)) {
            return true;
        }

        return $exam->isManagedBy($user);
    }

    private function findExam($id, $slug): Exam
    {
        return Exam::where('id', $id)
            ->where('slug', $slug)
            ->with(['subject:id,name', 'form:id,name', 'academicYear:id,name', 'gradingSystem:id,name'])
            ->firstOrFail();
    }

    private function examData(Exam $exam): array
    {
        return [
            'id' => $exam->id,
            'slug' => $exam->slug,
            'name' => $exam->name,
            'subject' => $exam->subject?->name,
            'form' => $exam->form?->name,
            'year' => $exam->academicYear?->name,
            'term' => $exam->term ?? null,
            'grading_system' => $exam->gradingSystem?->name,
            'status' => $exam->status,
            'results_visibility' => $exam->results_visibility,
        ];
    }

    private function schoolData(School $school): array
    {
        return [
            'id' => $school->id,
            'slug' => $school->slug,
            'name' => $school->name,
            'county' => $school->county?->name,
            'type' => $school->type,
        ];
    }
}
