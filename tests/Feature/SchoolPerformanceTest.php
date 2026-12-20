<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\County;
use App\Models\Exam;
use App\Models\ExamPaper;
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

class SchoolPerformanceTest extends TestCase
{
    use RefreshDatabase;

    private User $superAdmin;
    private User $examAdmin;
    private User $teacher;
    private Exam $exam;
    private School $alpha;
    private School $beta;
    private School $outsider;
    private ExamPaper $paper1;
    private ExamPaper $paper2;
    private Student $incompleteStudent;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::store(config('cache.default'))->flush();

        $county = County::forceCreate(['name' => 'Kisumu']);
        $year = AcademicYear::forceCreate(['name' => '2026', 'is_current' => true]);
        $form = Form::create(['name' => 'Form 4', 'slug' => 'form-4', 'level' => 4]);

        $subject = Subject::create([
            'name' => 'Chemistry',
            'slug' => 'chemistry',
            'code' => '233',
            'is_active' => true,
        ]);

        $sp1 = SubjectPaper::create([
            'subject_id' => $subject->id,
            'name' => 'Paper 1',
            'code' => '233/1',
            'position' => 1,
            'slug' => 'chem-paper-1',
        ]);

        $sp2 = SubjectPaper::create([
            'subject_id' => $subject->id,
            'name' => 'Paper 2',
            'code' => '233/2',
            'position' => 2,
            'slug' => 'chem-paper-2',
        ]);

        $gs = GradingSystem::create([
            'name' => 'KCSE Standard',
            'is_default' => true,
            'is_custom' => false,
        ]);

        Grading::insert([
            ['grading_system_id' => $gs->id, 'grade' => 'A', 'min_score' => 80, 'max_score' => 100, 'points' => 12, 'created_at' => now(), 'updated_at' => now()],
            ['grading_system_id' => $gs->id, 'grade' => 'B', 'min_score' => 65, 'max_score' => 79, 'points' => 9, 'created_at' => now(), 'updated_at' => now()],
            ['grading_system_id' => $gs->id, 'grade' => 'C', 'min_score' => 50, 'max_score' => 64, 'points' => 6, 'created_at' => now(), 'updated_at' => now()],
            ['grading_system_id' => $gs->id, 'grade' => 'D+', 'min_score' => 40, 'max_score' => 49, 'points' => 4, 'created_at' => now(), 'updated_at' => now()],
            ['grading_system_id' => $gs->id, 'grade' => 'E', 'min_score' => 0, 'max_score' => 39, 'points' => 1, 'created_at' => now(), 'updated_at' => now()],
        ]);

        $this->alpha = School::create(['county_id' => $county->id, 'name' => 'Agoro Sare High School', 'slug' => 'agoro-sare-high-school', 'type' => 'boys']);
        $this->beta = School::create(['county_id' => $county->id, 'name' => 'Maseno School', 'slug' => 'maseno-school', 'type' => 'boys']);
        $this->outsider = School::create(['county_id' => $county->id, 'name' => 'Outsider High', 'slug' => 'outsider-high', 'type' => 'mixed']);

        $this->superAdmin = User::create([
            'name' => 'Super Admin',
            'county_id' => $county->id,
            'school_id' => $this->alpha->id,
            'phone' => '0722000001',
            'email' => 'superadmin@example.com',
            'password' => 'password',
            'role' => 'super_admin',
            'status' => 'active',
        ]);

        $this->examAdmin = User::create([
            'name' => 'Exam Admin',
            'county_id' => $county->id,
            'school_id' => $this->alpha->id,
            'phone' => '0722000002',
            'email' => 'examadmin@example.com',
            'password' => 'password',
            'role' => 'exam_admin',
            'status' => 'active',
        ]);

        $this->teacher = User::create([
            'name' => 'Normal Teacher',
            'county_id' => $county->id,
            'school_id' => $this->alpha->id,
            'phone' => '0722000003',
            'email' => 'teacher@example.com',
            'password' => 'password',
            'role' => 'teacher',
            'status' => 'active',
        ]);

        $this->exam = Exam::create([
            'name' => 'Term 2 Joint Exam',
            'academic_year_id' => $year->id,
            'form_id' => $form->id,
            'subject_id' => $subject->id,
            'grading_system_id' => $gs->id,
            'status' => 'published',
            'results_visibility' => 'public',
            'mark_submission_mode' => 'admins_only',
            'created_by' => $this->superAdmin->id,
            'slug' => 'term-2-joint-exam',
        ]);

        // Weighted papers with different out_of values
        $this->paper1 = ExamPaper::create([
            'exam_id' => $this->exam->id,
            'subject_paper_id' => $sp1->id,
            'out_of' => 80,
            'percentage_contribution' => 40,
        ]);

        $this->paper2 = ExamPaper::create([
            'exam_id' => $this->exam->id,
            'subject_paper_id' => $sp2->id,
            'out_of' => 100,
            'percentage_contribution' => 60,
        ]);

        $this->exam->schools()->attach([$this->alpha->id, $this->beta->id]);

        $alphaEast = Stream::create(['school_id' => $this->alpha->id, 'form_id' => $form->id, 'name' => 'East', 'slug' => 'east']);
        $alphaWest = Stream::create(['school_id' => $this->alpha->id, 'form_id' => $form->id, 'name' => 'West', 'slug' => 'west']);
        $betaNorth = Stream::create(['school_id' => $this->beta->id, 'form_id' => $form->id, 'name' => 'North', 'slug' => 'north']);

        // Agoro Sare High School: 3 eligible students + 1 incomplete
        // s1 (Top): P1=72/80 (90% -> A, 12) * 40% = 36, P2=85/100 (85% -> A, 12) * 60% = 51 => overall = 87% -> A (12 pts)
        // s2:       P1=60/80 (75% -> B, 9) * 40% = 30,  P2=50/100 (50% -> C, 6) * 60% = 30 => overall = 60% -> C (6 pts)
        // s3:       P1=24/80 (30% -> E, 1) * 40% = 12,  P2=30/100 (30% -> E, 1) * 60% = 18 => overall = 30% -> E (1 pt)
        // Overall Mean Points = (12 + 6 + 1) / 3 = 6.3333 -> C (6 pts)
        // P1 Mean Points = (12 + 9 + 1) / 3 = 7.3333 -> B (diff to 6 is 1, diff to 9 is 2 -> wait! round(7.3333)=7 -> C=6 (diff 1), B=9 (diff 2) => C!)
        // P2 Mean Points = (12 + 6 + 1) / 3 = 6.3333 -> C
        $s1 = Student::create(['school_id' => $this->alpha->id, 'form_id' => $form->id, 'stream_id' => $alphaEast->id, 'admission_number' => '101', 'name' => 'Brian Ochieng', 'gender' => 'M']);
        $s2 = Student::create(['school_id' => $this->alpha->id, 'form_id' => $form->id, 'stream_id' => $alphaWest->id, 'admission_number' => '102', 'name' => 'Kevin Otieno', 'gender' => 'M']);
        $s3 = Student::create(['school_id' => $this->alpha->id, 'form_id' => $form->id, 'stream_id' => $alphaEast->id, 'admission_number' => '103', 'name' => 'Dennis Owino', 'gender' => 'M']);
        $this->incompleteStudent = Student::create(['school_id' => $this->alpha->id, 'form_id' => $form->id, 'stream_id' => $alphaWest->id, 'admission_number' => '104', 'name' => 'Incomplete Student', 'gender' => 'M']);

        // Maseno: 1 eligible student (80/80 = 100% -> A, 95/100 = 95% -> A) -> Mean 12.0000 (Rank #1)
        $m1 = Student::create(['school_id' => $this->beta->id, 'form_id' => $form->id, 'stream_id' => $betaNorth->id, 'admission_number' => '201', 'name' => 'Victor Mwangi', 'gender' => 'M']);

        Mark::insert([
            ['exam_id' => $this->exam->id, 'exam_paper_id' => $this->paper1->id, 'student_id' => $s1->id, 'score' => 72, 'created_at' => now(), 'updated_at' => now()],
            ['exam_id' => $this->exam->id, 'exam_paper_id' => $this->paper2->id, 'student_id' => $s1->id, 'score' => 85, 'created_at' => now(), 'updated_at' => now()],
            ['exam_id' => $this->exam->id, 'exam_paper_id' => $this->paper1->id, 'student_id' => $s2->id, 'score' => 60, 'created_at' => now(), 'updated_at' => now()],
            ['exam_id' => $this->exam->id, 'exam_paper_id' => $this->paper2->id, 'student_id' => $s2->id, 'score' => 50, 'created_at' => now(), 'updated_at' => now()],
            ['exam_id' => $this->exam->id, 'exam_paper_id' => $this->paper1->id, 'student_id' => $s3->id, 'score' => 24, 'created_at' => now(), 'updated_at' => now()],
            ['exam_id' => $this->exam->id, 'exam_paper_id' => $this->paper2->id, 'student_id' => $s3->id, 'score' => 30, 'created_at' => now(), 'updated_at' => now()],
            // Incomplete student only has Paper 1
            ['exam_id' => $this->exam->id, 'exam_paper_id' => $this->paper1->id, 'student_id' => $this->incompleteStudent->id, 'score' => 80, 'created_at' => now(), 'updated_at' => now()],
            // Maseno student
            ['exam_id' => $this->exam->id, 'exam_paper_id' => $this->paper1->id, 'student_id' => $m1->id, 'score' => 80, 'created_at' => now(), 'updated_at' => now()],
            ['exam_id' => $this->exam->id, 'exam_paper_id' => $this->paper2->id, 'student_id' => $m1->id, 'score' => 95, 'created_at' => now(), 'updated_at' => now()],
        ]);

        app(ExamResultSnapshotService::class)->build($this->exam->id, null, 'test_seed');
    }

    private function rankingUrl(): string
    {
        return "/exams/{$this->exam->id}/{$this->exam->slug}/results/schools";
    }

    private function schoolUrl(School $school): string
    {
        return "{$this->rankingUrl()}/{$school->id}/{$school->slug}";
    }

    public function test_role_based_access_control_on_ranking_and_school_performance(): void
    {
        // Super Admin: sees clickable links & can access ALL participating schools
        $this->actingAs($this->superAdmin)
            ->get($this->rankingUrl())
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('canViewSchoolDetails', true));

        $this->actingAs($this->superAdmin)->get($this->schoolUrl($this->alpha))->assertOk();
        $this->actingAs($this->superAdmin)->get($this->schoolUrl($this->beta))->assertOk();

        // Exam Admin: sees clickable links & can access ALL participating schools
        $this->actingAs($this->examAdmin)
            ->get($this->rankingUrl())
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('canViewSchoolDetails', true));

        $this->actingAs($this->examAdmin)->get($this->schoolUrl($this->alpha))->assertOk();
        $this->actingAs($this->examAdmin)->get($this->schoolUrl($this->beta))->assertOk();

        // Ordinary Teacher: can view School Ranking with links disabled, gets HTTP 403 on details & API
        $this->actingAs($this->teacher)
            ->get($this->rankingUrl())
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('canViewSchoolDetails', false));

        $this->actingAs($this->teacher)->get($this->schoolUrl($this->alpha))->assertForbidden();
        $this->actingAs($this->teacher)->getJson("{$this->schoolUrl($this->alpha)}/data")->assertForbidden();

        // Non-participating school returns 404 even for Super Admin
        $this->actingAs($this->superAdmin)->get($this->schoolUrl($this->outsider))->assertNotFound();
    }

    public function test_school_performance_reconciles_with_ranking_papers_and_student_averages(): void
    {
        $response = $this->actingAs($this->superAdmin)->get($this->schoolUrl($this->alpha));

        $response->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Results/SchoolPerformance')
            ->where('school.name', 'Agoro Sare High School')
            ->where('exam.name', 'Term 2 Joint Exam')
            // Reconciles with School Ranking (Rank #2 behind Maseno)
            ->where('performance.overview.position', 2)
            ->where('performance.overview.entry', 3)
            ->where('performance.overview.mean_score', '6.3333')
            ->where('performance.overview.mean_grade', 'C')
            // Performance by Paper
            ->has('performance.papers', 2)
            ->where('performance.papers.0.name', 'Paper 1')
            ->where('performance.papers.0.mean_score', '7.3333')
            ->where('performance.papers.0.mean_grade', 'C')
            ->where('performance.papers.1.name', 'Paper 2')
            ->where('performance.papers.1.mean_score', '6.3333')
            ->where('performance.papers.1.mean_grade', 'C')
            // Individual Student Performance (incomplete student excluded, whole-number averages, ranked desc)
            ->where('performance.students.meta.total', 3)
            ->has('performance.students.data', 3)
            ->where('performance.students.data.0.adm', '101')
            ->where('performance.students.data.0.name', 'Brian Ochieng')
            ->where('performance.students.data.0.position', 1)
            ->where('performance.students.data.0.stream', 'East')
            ->where('performance.students.data.0.avg', 87)
            ->where('performance.students.data.0.grade', 'A')
            ->where('performance.students.data.0.papers.' . $this->paper1->id . '.score', 72)
            ->where('performance.students.data.0.papers.' . $this->paper1->id . '.grade', 'A')
            ->where('performance.students.data.0.papers.' . $this->paper2->id . '.score', 85)
            ->where('performance.students.data.0.papers.' . $this->paper2->id . '.grade', 'A')
            ->where('performance.students.data.1.adm', '102')
            ->where('performance.students.data.1.position', 2)
            ->where('performance.students.data.1.avg', 60)
            ->where('performance.students.data.1.grade', 'C')
            ->where('performance.students.data.2.adm', '103')
            ->where('performance.students.data.2.position', 3)
            ->where('performance.students.data.2.avg', 30)
            ->where('performance.students.data.2.grade', 'E')
        );

        // Cross-check directly against School Ranking JSON payload
        $rankingSchool = collect(
            $this->actingAs($this->superAdmin)->getJson("{$this->rankingUrl()}/data")->json('ranking.schools')
        )->firstWhere('school_id', $this->alpha->id);

        $this->assertSame(3, $rankingSchool['entry']);
        $this->assertSame('6.3333', $rankingSchool['mean_score']);
        $this->assertSame('C', $rankingSchool['mean_grade']);
        $this->assertSame(2, $rankingSchool['position']);
    }

    public function test_school_performance_pagination_and_search_work_from_cache(): void
    {
        $service = app(ExamResultSnapshotService::class);
        $snapshot = $service->getActiveSnapshot($this->exam);

        // Populate cache first
        $this->actingAs($this->superAdmin)->get($this->schoolUrl($this->alpha))->assertOk();
        $cacheKey = $service->schoolPerformanceCacheKey($this->exam, $this->alpha->id, $snapshot->version);
        $this->assertTrue(Cache::store(config('cache.default'))->has($cacheKey));

        // Verify subsequent searches/requests do NOT trigger ExamResultService::compute()
        $mock = $this->mock(ExamResultService::class);
        $mock->shouldNotReceive('compute');
        $this->app->forgetInstance(ExamResultSnapshotService::class);

        $searchRes = $this->actingAs($this->superAdmin)
            ->getJson("{$this->schoolUrl($this->alpha)}/data?search=West");

        $searchRes->assertOk()
            ->assertJsonPath('performance.students.meta.total', 1)
            ->assertJsonPath('performance.students.data.0.adm', '102')
            ->assertJsonPath('performance.students.data.0.stream', 'West');
    }

    public function test_school_performance_cache_invalidates_when_marks_update(): void
    {
        $service = app(ExamResultSnapshotService::class);
        $initialSnapshot = $service->getActiveSnapshot($this->exam);
        $oldKey = $service->schoolPerformanceCacheKey($this->exam, $this->alpha->id, $initialSnapshot->version);

        $this->actingAs($this->superAdmin)->get($this->schoolUrl($this->alpha))->assertOk();
        $this->assertTrue(Cache::store(config('cache.default'))->has($oldKey));

        // Complete the previously incomplete student (P1=80/80=100%, now add P2=100/100=100% -> A, 12 pts)
        Mark::create([
            'exam_id' => $this->exam->id,
            'exam_paper_id' => $this->paper2->id,
            'student_id' => $this->incompleteStudent->id,
            'score' => 100,
        ]);

        // Old per-school cache key was immediately evicted
        $this->assertFalse(Cache::store(config('cache.default'))->has($oldKey));

        // Fetching again reflects Entry = 4 and new #1 student inside Agoro Sare (adm 104, avg 100)
        $updated = $this->actingAs($this->superAdmin)->getJson("{$this->schoolUrl($this->alpha)}/data");
        $updated->assertOk()
            ->assertJsonPath('performance.overview.entry', 4)
            ->assertJsonPath('performance.students.meta.total', 4)
            ->assertJsonPath('performance.students.data.0.adm', '104')
            ->assertJsonPath('performance.students.data.0.avg', 100)
            ->assertJsonPath('performance.students.data.0.position', 1);

        $this->assertGreaterThan($initialSnapshot->version, $updated->json('performance.version'));
    }
}
