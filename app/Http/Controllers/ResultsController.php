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
            'canSearchAllSchools' => $this->isAdminForExam($request->user(), $resolved),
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

    /**
     * Live search for a student within this examination by admission number.
     * Super Admins and authorized Exam Admins can search all participating schools;
     * normal teachers are restricted to their own school.
     */
    public function searchStudent(Request $request, $id, $slug): JsonResponse|RedirectResponse
    {
        $exam = $this->resolveAuthorizedPublishedExam($request, $id, $slug);
        if ($exam instanceof RedirectResponse) {
            return $request->expectsJson()
                ? response()->json(['message' => 'Exam results are still being processed.'], 423)
                : $exam;
        }

        $user = $request->user();
        $isAdmin = $this->isAdminForExam($user, $exam);
        $schoolScope = $isAdmin ? null : (int) ($user?->school_id ?? 0);

        $snapshot = $this->snapshotService->getActiveSnapshotMeta($exam);
        $query = (string) $request->input('q', '');

        $students = $this->snapshotService->searchStudentsInSnapshot(
            exam: $exam,
            snapshot: $snapshot,
            query: $query,
            schoolId: $schoolScope,
        );

        return response()->json([
            'is_admin' => $isAdmin,
            'students' => $students,
        ]);
    }

    /**
     * Display a single student's examination result breakdown.
     */
    public function studentResult(Request $request, $id, $slug, int $student)
    {
        $exam = $this->resolveAuthorizedPublishedExam($request, $id, $slug);
        if ($exam instanceof RedirectResponse) {
            return $exam;
        }

        $user = $request->user();
        $isAdmin = $this->isAdminForExam($user, $exam);
        $snapshot = $this->snapshotService->getActiveSnapshotMeta($exam);

        $result = $this->snapshotService->getSingleStudentResultPayload($exam, $snapshot, $student);
        abort_if($result === null, 404);

        if (! $isAdmin && (int) ($user?->school_id ?? 0) !== (int) $result['school_id']) {
            abort(403);
        }

        return Inertia::render('Results/StudentResult', [
            'exam' => $this->examData($exam),
            'student' => $result,
            'isAdmin' => $isAdmin,
            'resultsUrl' => route('exams.results.show', [$exam->id, $exam->slug]),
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

    /** Results strictly scoped to the authenticated user's own school (no URL school parameter). */
    public function mySchoolResults(Request $request, $id, $slug)
    {
        $context = $this->resolveMySchoolContext($request, $id, $slug);
        if ($context instanceof RedirectResponse) {
            return $context;
        }

        if (isset($context['notice'])) {
            return Inertia::render('Results/MySchoolResults', [
                'exam' => $this->examData($context['exam']),
                'school' => $context['school'] ? $this->schoolData($context['school']) : null,
                'hasSchool' => false,
                'notice' => $context['notice'],
                'results' => null,
                'resultsUrl' => route('exams.results.show', [$context['exam']->id, $context['exam']->slug]),
                'dataUrl' => route('exams.results.my-school.data', [$context['exam']->id, $context['exam']->slug]),
            ]);
        }

        /** @var Exam $exam */
        $exam = $context['exam'];
        /** @var School $school */
        $school = $context['school'];

        $snapshot = $this->snapshotService->getActiveSnapshotMeta($exam);
        $results = $this->snapshotService->getMySchoolResultsPayload(
            exam: $exam,
            schoolId: $school->id,
            snapshot: $snapshot,
            page: (int) $request->integer('page', 1),
            perPage: (int) $request->integer('per_page', 50),
            search: (string) $request->input('search', ''),
            stream: (string) $request->input('stream', ''),
            gender: (string) $request->input('gender', ''),
            grade: (string) $request->input('grade', ''),
            sort: (string) $request->input('sort', 'position'),
            direction: (string) $request->input('direction', 'asc'),
        );

        return Inertia::render('Results/MySchoolResults', [
            'exam' => $this->examData($exam),
            'school' => $this->schoolData($school),
            'hasSchool' => true,
            'notice' => null,
            'results' => $results,
            'resultsUrl' => route('exams.results.show', [$exam->id, $exam->slug]),
            'dataUrl' => route('exams.results.my-school.data', [$exam->id, $exam->slug]),
        ]);
    }

    /** Server-side search/filter/sort/pagination JSON endpoint for My School Results. */
    public function mySchoolResultsData(Request $request, $id, $slug): JsonResponse|RedirectResponse
    {
        $context = $this->resolveMySchoolContext($request, $id, $slug);
        if ($context instanceof RedirectResponse) {
            return $request->expectsJson()
                ? response()->json(['message' => 'Exam results are still being processed.'], 423)
                : $context;
        }

        if (isset($context['notice'])) {
            return response()->json(['message' => $context['notice']], 422);
        }

        /** @var Exam $exam */
        $exam = $context['exam'];
        /** @var School $school */
        $school = $context['school'];

        $snapshot = $this->snapshotService->getActiveSnapshotMeta($exam);
        $results = $this->snapshotService->getMySchoolResultsPayload(
            exam: $exam,
            schoolId: $school->id,
            snapshot: $snapshot,
            page: (int) $request->integer('page', 1),
            perPage: (int) $request->integer('per_page', 50),
            search: (string) $request->input('search', ''),
            stream: (string) $request->input('stream', ''),
            gender: (string) $request->input('gender', ''),
            grade: (string) $request->input('grade', ''),
            sort: (string) $request->input('sort', 'position'),
            direction: (string) $request->input('direction', 'asc'),
        );

        return response()->json([
            'exam' => $this->examData($exam),
            'school' => $this->schoolData($school),
            'results' => $results,
        ]);
    }

    public function processing(Request $request, $id, $slug)
    {
        $exam = $this->findExam($id, $slug);
        $user = $request->user();

        abort_unless($exam->isManagedBy($user) || $exam->hasSchoolId($user->school_id), 403);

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

    private function resolveMySchoolContext(Request $request, $id, $slug): array|RedirectResponse
    {
        $exam = $this->findExam($id, $slug);
        $user = $request->user();

        if (! $user) {
            abort(403);
        }

        // Resolve school strictly from the authenticated user relationship (never from request params).
        $school = $user->school_id
            ? $user->school()->with('county:id,name')->first()
            : null;

        if (! $school) {
            return [
                'exam' => $exam,
                'school' => null,
                'notice' => 'Your account is not associated with any school. Please contact your administrator.',
            ];
        }

        if (! $exam->hasSchoolId($school->id)) {
            if ($user->isSuperAdmin()) {
                return [
                    'exam' => $exam,
                    'school' => $school,
                    'notice' => "Your assigned school ({$school->name}) is not participating in this examination.",
                ];
            }

            abort(403);
        }

        if ($user->isTeacher() && ($exam->status !== 'published' || $exam->results_visibility === 'admins_only')) {
            return redirect()->route('exams.processing', [$exam->id, $exam->slug]);
        }

        if ($exam->status !== 'published') {
            return redirect()->route('exams.processing', [$exam->id, $exam->slug]);
        }

        return [
            'exam' => $exam,
            'school' => $school,
        ];
    }

    private function resolveAuthorizedPublishedExam(Request $request, $id, $slug): Exam|RedirectResponse
    {
        $exam = $this->findExam($id, $slug);
        $user = $request->user();

        abort_unless($exam->isManagedBy($user) || $exam->hasSchoolId($user->school_id), 403);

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
        return $user ? $exam->isManagedBy($user) : false;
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
