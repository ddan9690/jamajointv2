<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\County;
use App\Models\Exam;
use App\Models\ExamPaper;
use App\Models\ExamResultSnapshot;
use App\Models\Form;
use App\Models\Grading;
use App\Models\GradingSystem;
use App\Models\Mark;
use App\Models\School;
use App\Models\Stream;
use App\Models\Student;
use App\Models\Subject;
use App\Models\SubjectPaper;
use App\Models\User;
use App\Services\ExamResultService;
use App\Services\ExamResultSnapshotService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class SchoolRankingTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private Exam $exam;
    private School $alpha;
    private School $beta;
    private School $gamma;
    private School $outsider;
    private ExamPaper $paper1;
    private ExamPaper $paper2;
    private Stream $alphaStream;
    private Stream $betaStream;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::store(config('cache.default'))->flush();

        $county = County::forceCreate(['name' => 'Nairobi']);

        $year = AcademicYear::forceCreate([
            'name' => '2026',
            'is_current' => true,
        ]);

        $form = Form::create([
            'name' => 'Form 4',
            'slug' => 'form-4',
            'level' => 4,
        ]);

        $subject = Subject::create([
            'name' => 'Mathematics',
            'slug' => 'mathematics',
            'code' => '121',
            'is_active' => true,
        ]);

        $sp1 = SubjectPaper::create([
            'subject_id' => $subject->id,
            'name' => 'Paper 1',
            'code' => '121/1',
            'position' => 1,
            'slug' => 'math-paper-1',
        ]);

        $sp2 = SubjectPaper::create([
            'subject_id' => $subject->id,
            'name' => 'Paper 2',
            'code' => '121/2',
            'position' => 2,
            'slug' => 'math-paper-2',
        ]);

        // Custom grading system to verify dynamic grade columns (no hardcoded KCSE grades)
        $gs = GradingSystem::create([
            'name' => 'Custom 4-Band',
            'is_default' => false,
            'is_custom' => true,
        ]);

        Grading::insert([
            ['grading_system_id' => $gs->id, 'grade' => 'D1', 'min_score' => 75, 'max_score' => 100, 'points' => 6, 'created_at' => now(), 'updated_at' => now()],
            ['grading_system_id' => $gs->id, 'grade' => 'C1', 'min_score' => 55, 'max_score' => 74, 'points' => 4, 'created_at' => now(), 'updated_at' => now()],
            ['grading_system_id' => $gs->id, 'grade' => 'P1', 'min_score' => 40, 'max_score' => 54, 'points' => 2, 'created_at' => now(), 'updated_at' => now()],
            ['grading_system_id' => $gs->id, 'grade' => 'F1', 'min_score' => 0, 'max_score' => 39, 'points' => 1, 'created_at' => now(), 'updated_at' => now()],
        ]);

        $this->alpha = School::create(['county_id' => $county->id, 'name' => 'Alpha High', 'slug' => 'alpha-high', 'type' => 'mixed']);
        $this->beta = School::create(['county_id' => $county->id, 'name' => 'Beta Academy', 'slug' => 'beta-academy', 'type' => 'mixed']);
        $this->gamma = School::create(['county_id' => $county->id, 'name' => 'Gamma Girls', 'slug' => 'gamma-girls', 'type' => 'girls']);
        $this->outsider = School::create(['county_id' => $county->id, 'name' => 'Outsider School', 'slug' => 'outsider-school', 'type' => 'boys']);

        $this->admin = User::create([
            'name' => 'Super Admin',
            'county_id' => $county->id,
            'school_id' => $this->alpha->id,
            'phone' => '0711000001',
            'email' => 'super@example.com',
            'password' => 'password',
            'role' => 'super_admin',
            'status' => 'active',
        ]);

        $this->exam = Exam::create([
            'name' => 'Term 1 Joint Mock',
            'academic_year_id' => $year->id,
            'form_id' => $form->id,
            'subject_id' => $subject->id,
            'grading_system_id' => $gs->id,
            'status' => 'published',
            'results_visibility' => 'public',
            'mark_submission_mode' => 'admins_only',
            'created_by' => $this->admin->id,
            'slug' => 'term-1-joint-mock',
        ]);

        $this->paper1 = ExamPaper::create([
            'exam_id' => $this->exam->id,
            'subject_paper_id' => $sp1->id,
            'out_of' => 100,
            'percentage_contribution' => 50,
        ]);

        $this->paper2 = ExamPaper::create([
            'exam_id' => $this->exam->id,
            'subject_paper_id' => $sp2->id,
            'out_of' => 100,
            'percentage_contribution' => 50,
        ]);

        $this->exam->schools()->attach([$this->alpha->id, $this->beta->id, $this->gamma->id]);

        $this->alphaStream = Stream::create(['school_id' => $this->alpha->id, 'form_id' => $form->id, 'name' => 'East', 'slug' => 'east']);
        $this->betaStream = Stream::create(['school_id' => $this->beta->id, 'form_id' => $form->id, 'name' => 'North', 'slug' => 'north']);

        // Alpha High: 1 complete student (80, 80 -> avg 80 -> D1, 6 pts, pass) + 1 INCOMPLETE student (90 only -> excluded!)
        $a1 = Student::create(['school_id' => $this->alpha->id, 'form_id' => $form->id, 'stream_id' => $this->alphaStream->id, 'admission_number' => 'A1', 'name' => 'Alice', 'gender' => 'F']);
        $a2 = Student::create(['school_id' => $this->alpha->id, 'form_id' => $form->id, 'stream_id' => $this->alphaStream->id, 'admission_number' => 'A2', 'name' => 'Incomplete Bob', 'gender' => 'M']);

        Mark::insert([
            ['exam_id' => $this->exam->id, 'exam_paper_id' => $this->paper1->id, 'student_id' => $a1->id, 'score' => 80, 'created_at' => now(), 'updated_at' => now()],
            ['exam_id' => $this->exam->id, 'exam_paper_id' => $this->paper2->id, 'student_id' => $a1->id, 'score' => 80, 'created_at' => now(), 'updated_at' => now()],
            ['exam_id' => $this->exam->id, 'exam_paper_id' => $this->paper1->id, 'student_id' => $a2->id, 'score' => 90, 'created_at' => now(), 'updated_at' => now()],
        ]);

        // Beta Academy: 3 complete students:
        // b1: 80/80 -> avg 80 -> D1 (6 pts, pass)
        // b2: 60/60 -> avg 60 -> C1 (4 pts, pass)
        // b3: 30/30 -> avg 30 -> F1 (1 pt, fail)
        // Total = 11 / 3 = 3.6667 (C1), % Pass = 66.67%
        $b1 = Student::create(['school_id' => $this->beta->id, 'form_id' => $form->id, 'stream_id' => $this->betaStream->id, 'admission_number' => 'B1', 'name' => 'Carol', 'gender' => 'F']);
        $b2 = Student::create(['school_id' => $this->beta->id, 'form_id' => $form->id, 'stream_id' => $this->betaStream->id, 'admission_number' => 'B2', 'name' => 'David', 'gender' => 'M']);
        $b3 = Student::create(['school_id' => $this->beta->id, 'form_id' => $form->id, 'stream_id' => $this->betaStream->id, 'admission_number' => 'B3', 'name' => 'Eve', 'gender' => 'F']);

        Mark::insert([
            ['exam_id' => $this->exam->id, 'exam_paper_id' => $this->paper1->id, 'student_id' => $b1->id, 'score' => 80, 'created_at' => now(), 'updated_at' => now()],
            ['exam_id' => $this->exam->id, 'exam_paper_id' => $this->paper2->id, 'student_id' => $b1->id, 'score' => 80, 'created_at' => now(), 'updated_at' => now()],
            ['exam_id' => $this->exam->id, 'exam_paper_id' => $this->paper1->id, 'student_id' => $b2->id, 'score' => 60, 'created_at' => now(), 'updated_at' => now()],
            ['exam_id' => $this->exam->id, 'exam_paper_id' => $this->paper2->id, 'student_id' => $b2->id, 'score' => 60, 'created_at' => now(), 'updated_at' => now()],
            ['exam_id' => $this->exam->id, 'exam_paper_id' => $this->paper1->id, 'student_id' => $b3->id, 'score' => 30, 'created_at' => now(), 'updated_at' => now()],
            ['exam_id' => $this->exam->id, 'exam_paper_id' => $this->paper2->id, 'student_id' => $b3->id, 'score' => 30, 'created_at' => now(), 'updated_at' => now()],
        ]);

        // Gamma Girls: participating school with 0 eligible entries
        // Overall across all 4 eligible students:
        // Grades: D1=2, C1=1, P1=0, F1=1 => total points = 12 + 4 + 1 = 17 / 4 = 4.2500 (C1)
        // NOTE: average of school means would be (6 + 3.6667)/2 = 4.8333 — MUST NOT match that!
        // Overall % pass: 3 / 4 = 75.00%

        // Rebuild snapshot cleanly after bulk Mark::insert() (which bypasses MarkObserver by design).
        app(ExamResultSnapshotService::class)->build($this->exam->id, null, 'test_seed');
    }

    private function rankingUrl(): string
    {
        return "/exams/{$this->exam->id}/{$this->exam->slug}/results/schools";
    }

    public function test_school_ranking_orders_schools_uses_dynamic_grades_and_matches_results_overall_summary(): void
    {
        $response = $this->actingAs($this->admin)->get($this->rankingUrl());

        $response->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Results/SchoolRanking')
            ->where('exam.name', 'Term 1 Joint Mock')
            ->where('exam.year', '2026')
            ->where('exam.form', 'Form 4')
            ->where('ranking.participating_schools_count', 3)
            ->where('ranking.grades', ['D1', 'C1', 'P1', 'F1'])
            ->has('ranking.schools', 3)
            // Position 1: Alpha High (incomplete student excluded -> Entry = 1)
            ->where('ranking.schools.0.name', 'Alpha High')
            ->where('ranking.schools.0.position', 1)
            ->where('ranking.schools.0.entry', 1)
            ->where('ranking.schools.0.mean_score', '6.0000')
            ->where('ranking.schools.0.mean_grade', 'D1')
            ->where('ranking.schools.0.pass_percentage', '100.00')
            ->where('ranking.schools.0.grades', ['D1' => 1, 'C1' => 0, 'P1' => 0, 'F1' => 0])
            // Position 2: Beta Academy
            ->where('ranking.schools.1.name', 'Beta Academy')
            ->where('ranking.schools.1.position', 2)
            ->where('ranking.schools.1.entry', 3)
            ->where('ranking.schools.1.mean_score', '3.6667')
            ->where('ranking.schools.1.mean_grade', 'C1')
            ->where('ranking.schools.1.pass_percentage', '66.67')
            ->where('ranking.schools.1.grades', ['D1' => 1, 'C1' => 1, 'P1' => 0, 'F1' => 1])
            // 0-entry participating school at bottom
            ->where('ranking.schools.2.name', 'Gamma Girls')
            ->where('ranking.schools.2.position', null)
            ->where('ranking.schools.2.has_entries', false)
            ->where('ranking.schools.2.entry', 0)
            ->where('ranking.schools.2.mean_score', '0.0000')
            // OVERALL row MUST equal aggregate across all 4 eligible students (NOT avg of school means)
            ->where('ranking.overall.entry', 4)
            ->where('ranking.overall.mean_score', '4.2500')
            ->where('ranking.overall.mean_grade', 'C1')
            ->where('ranking.overall.pass_percentage', '75.00')
            ->where('ranking.overall.grades', ['D1' => 2, 'C1' => 1, 'P1' => 0, 'F1' => 1])
        );

        // Cross-check Results Index view receives exact same summary values from snapshot
        $resultsPage = $this->actingAs($this->admin)
            ->get("/exams/{$this->exam->id}/{$this->exam->slug}/results");

        $resultsPage->assertOk();
        $resultsPage->assertViewHas('results', function (array $results) {
            return $results['total_students_count'] === 4
                && $results['mean_score'] === '4.2500'
                && $results['mean_grade'] === 'C1'
                && $results['pass_percentage'] === '75.00'
                && $results['participating_schools_count'] === 3;
        });

        // Results Index links directly to School Ranking
        $resultsPage->assertSee($this->rankingUrl());
    }

    public function test_school_ranking_reuses_snapshot_and_cache_without_recomputing(): void
    {
        $service = app(ExamResultSnapshotService::class);
        $snapshot = $service->build($this->exam->id, null, 'initial');

        // Verify cache hit avoids calling ExamResultService::compute()
        $mockResultService = $this->mock(ExamResultService::class);
        $mockResultService->shouldNotReceive('compute');
        $mockResultService->shouldReceive('orderedGradeLabels')->andReturn(['D1', 'C1', 'P1', 'F1']);

        $this->app->forgetInstance(ExamResultSnapshotService::class);

        // First call populates school ranking cache from existing snapshot
        $this->actingAs($this->admin)->get($this->rankingUrl())->assertOk();

        $cacheKey = app(ExamResultSnapshotService::class)->schoolRankingCacheKey($this->exam, $snapshot->version);
        $this->assertTrue(Cache::store(config('cache.default'))->has($cacheKey));

        // Second call serves directly from school ranking cache
        $json = $this->actingAs($this->admin)->getJson("{$this->rankingUrl()}/data");
        $json->assertOk()
            ->assertJsonPath('ranking.version', $snapshot->version)
            ->assertJsonPath('ranking.overall.mean_score', '4.2500');
    }

    public function test_school_ranking_cache_invalidates_when_marks_change(): void
    {
        $service = app(ExamResultSnapshotService::class);
        $firstSnapshot = $service->build($this->exam->id, null, 'initial');
        $this->actingAs($this->admin)->get($this->rankingUrl())->assertOk();

        $oldKey = $service->schoolRankingCacheKey($this->exam, $firstSnapshot->version);
        $this->assertTrue(Cache::store(config('cache.default'))->has($oldKey));

        // Complete the previously incomplete Alpha student (A2: P1=90, now add P2=90 -> avg 90 -> D1)
        $incompleteStudent = Student::where('admission_number', 'A2')->firstOrFail();
        Mark::create([
            'exam_id' => $this->exam->id,
            'exam_paper_id' => $this->paper2->id,
            'student_id' => $incompleteStudent->id,
            'score' => 90,
        ]);

        // Old ranking cache was invalidated immediately by MarkObserver -> ExamSnapshotInvalidator
        $this->assertFalse(Cache::store(config('cache.default'))->has($oldKey));

        // Re-fetching builds/uses newer version and reflects Entry = 5 (Alpha=2, Beta=3)
        $updated = $this->actingAs($this->admin)->getJson("{$this->rankingUrl()}/data");
        $updated->assertOk()
            ->assertJsonPath('ranking.overall.entry', 5)
            ->assertJsonPath('ranking.schools.0.entry', 2)
            ->assertJsonPath('ranking.overall.mean_score', '4.6000')
            ->assertJsonPath('ranking.overall.pass_percentage', '80.00');

        $this->assertGreaterThan($firstSnapshot->version, $updated->json('ranking.version'));
    }

    public function test_legacy_snapshot_missing_grade_distributions_upgrades_automatically(): void
    {
        ExamResultSnapshot::where('exam_id', $this->exam->id)->delete();
        Cache::store(config('cache.default'))->flush();

        ExamResultSnapshot::create([
            'exam_id' => $this->exam->id,
            'version' => 1,
            'status' => ExamResultSnapshot::STATUS_READY,
            'is_current' => true,
            'trigger_reason' => 'legacy',
            'participating_schools_count' => 3,
            'total_students_count' => 4,
            'male_students_count' => 1,
            'female_students_count' => 3,
            'mean_score' => '4.2500',
            'mean_grade' => 'C1',
            'pass_percentage' => 75.00,
            'paper_performance' => [],
            // Missing 'grades' and 'mean_points' and 0-entry school
            'school_rankings' => [
                ['school_id' => $this->alpha->id, 'name' => 'Alpha High', 'total_students' => 1, 'mean_score' => '6.0000', 'mean_grade' => 'D1', 'pass_percentage' => 100.0],
            ],
            'student_standings' => [],
            'computed_at' => now(),
        ]);

        $response = $this->actingAs($this->admin)->getJson("{$this->rankingUrl()}/data");
        $response->assertOk()
            ->assertJsonPath('ranking.version', 2)
            ->assertJsonPath('ranking.grades', ['D1', 'C1', 'P1', 'F1'])
            ->assertJsonPath('ranking.overall.grades.D1', 2)
            ->assertJsonPath('ranking.overall.grades.C1', 1)
            ->assertJsonPath('ranking.overall.grades.F1', 1)
            ->assertJsonCount(3, 'ranking.schools');
    }

    public function test_teacher_visibility_guard_and_school_isolation(): void
    {
        $teacher = User::create([
            'name' => 'Alpha Teacher',
            'school_id' => $this->alpha->id,
            'phone' => '0711000002',
            'email' => 'teacher@example.com',
            'password' => 'password',
            'role' => 'teacher',
            'status' => 'active',
        ]);

        $outsiderTeacher = User::create([
            'name' => 'Outsider Teacher',
            'school_id' => $this->outsider->id,
            'phone' => '0711000003',
            'email' => 'outsider@example.com',
            'password' => 'password',
            'role' => 'teacher',
            'status' => 'active',
        ]);

        // Public visibility allows participating teacher
        $this->actingAs($teacher)->get($this->rankingUrl())->assertOk();

        // Non-participating school teacher is forbidden
        $this->actingAs($outsiderTeacher)->get($this->rankingUrl())->assertForbidden();

        // admins_only visibility redirects normal teacher to processing page
        $this->exam->update(['results_visibility' => 'admins_only']);

        $this->actingAs($teacher)
            ->get($this->rankingUrl())
            ->assertRedirect(route('exams.processing', [$this->exam->id, $this->exam->slug]));

        $this->actingAs($teacher)
            ->getJson("{$this->rankingUrl()}/data")
            ->assertStatus(423);
    }
}
