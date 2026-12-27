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
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class MySchoolResultsTest extends TestCase
{
    use RefreshDatabase;

    private User $alphaAdmin;
    private User $alphaTeacher;
    private User $outsiderTeacher;
    private User $noSchoolUser;
    private User $superAdminOutsider;
    private Exam $exam;
    private Form $form;
    private School $alpha;
    private School $beta;
    private School $outsider;
    private Stream $alphaEast;
    private Stream $alphaWest;
    private Stream $betaNorth;
    private ExamPaper $paper1;
    private ExamPaper $paper2;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::store(config('cache.default'))->flush();

        $county = County::forceCreate(['name' => 'Nyeri']);
        $year = AcademicYear::forceCreate(['name' => '2026', 'is_current' => true]);
        $this->form = Form::create(['name' => 'Form 4', 'slug' => 'form-4', 'level' => 4]);

        $subject = Subject::create([
            'name' => 'English',
            'slug' => 'english',
            'code' => '101',
            'is_active' => true,
        ]);

        // Create out of position order to verify dynamic configured ordering
        $sp2 = SubjectPaper::create([
            'subject_id' => $subject->id,
            'name' => 'Paper 2',
            'code' => '101/2',
            'position' => 2,
            'slug' => 'eng-paper-2',
        ]);
        $sp1 = SubjectPaper::create([
            'subject_id' => $subject->id,
            'name' => 'Paper 1',
            'code' => '101/1',
            'position' => 1,
            'slug' => 'eng-paper-1',
        ]);

        // Custom grading system where alphabetical != point ordering (A=12, A-=11, B+=10, B=9, C=6, E=1)
        $gs = GradingSystem::create([
            'name' => 'Joint Scale',
            'is_default' => false,
            'is_custom' => true,
        ]);

        Grading::insert([
            ['grading_system_id' => $gs->id, 'grade' => 'A', 'min_score' => 80, 'max_score' => 100, 'points' => 12, 'created_at' => now(), 'updated_at' => now()],
            ['grading_system_id' => $gs->id, 'grade' => 'A-', 'min_score' => 75, 'max_score' => 79, 'points' => 11, 'created_at' => now(), 'updated_at' => now()],
            ['grading_system_id' => $gs->id, 'grade' => 'B+', 'min_score' => 70, 'max_score' => 74, 'points' => 10, 'created_at' => now(), 'updated_at' => now()],
            ['grading_system_id' => $gs->id, 'grade' => 'B', 'min_score' => 60, 'max_score' => 69, 'points' => 9, 'created_at' => now(), 'updated_at' => now()],
            ['grading_system_id' => $gs->id, 'grade' => 'C', 'min_score' => 45, 'max_score' => 59, 'points' => 6, 'created_at' => now(), 'updated_at' => now()],
            ['grading_system_id' => $gs->id, 'grade' => 'E', 'min_score' => 0, 'max_score' => 44, 'points' => 1, 'created_at' => now(), 'updated_at' => now()],
        ]);

        $this->alpha = School::create(['county_id' => $county->id, 'name' => 'Alpha High', 'slug' => 'alpha-high', 'type' => 'mixed']);
        $this->beta = School::create(['county_id' => $county->id, 'name' => 'Beta Academy', 'slug' => 'beta-academy', 'type' => 'mixed']);
        $this->outsider = School::create(['county_id' => $county->id, 'name' => 'Outsider School', 'slug' => 'outsider-school', 'type' => 'mixed']);

        $this->alphaAdmin = User::create([
            'name' => 'Alpha Admin',
            'county_id' => $county->id,
            'school_id' => $this->alpha->id,
            'phone' => '0755000001',
            'email' => 'alpha-admin@example.com',
            'password' => 'password',
            'role' => 'exam_admin',
            'status' => 'active',
        ]);

        $this->alphaTeacher = User::create([
            'name' => 'Alpha Teacher',
            'county_id' => $county->id,
            'school_id' => $this->alpha->id,
            'phone' => '0755000002',
            'email' => 'alpha-teacher@example.com',
            'password' => 'password',
            'role' => 'teacher',
            'status' => 'active',
        ]);

        $this->outsiderTeacher = User::create([
            'name' => 'Outsider Teacher',
            'county_id' => $county->id,
            'school_id' => $this->outsider->id,
            'phone' => '0755000003',
            'email' => 'outsider-teacher@example.com',
            'password' => 'password',
            'role' => 'teacher',
            'status' => 'active',
        ]);

        $this->noSchoolUser = User::create([
            'name' => 'No School User',
            'county_id' => $county->id,
            'school_id' => null,
            'phone' => '0755000004',
            'email' => 'noschool@example.com',
            'password' => 'password',
            'role' => 'teacher',
            'status' => 'active',
        ]);

        $this->superAdminOutsider = User::create([
            'name' => 'Super Outsider',
            'county_id' => $county->id,
            'school_id' => $this->outsider->id,
            'phone' => '0755000005',
            'email' => 'super-outsider@example.com',
            'password' => 'password',
            'role' => 'super_admin',
            'status' => 'active',
        ]);

        $this->exam = Exam::create([
            'name' => 'Nyeri Joint Mock',
            'academic_year_id' => $year->id,
            'form_id' => $this->form->id,
            'subject_id' => $subject->id,
            'grading_system_id' => $gs->id,
            'status' => 'published',
            'results_visibility' => 'public',
            'mark_submission_mode' => 'admins_only',
            'created_by' => $this->alphaAdmin->id,
            'slug' => 'nyeri-joint-mock',
        ]);

        $this->paper2 = ExamPaper::create([
            'exam_id' => $this->exam->id,
            'subject_paper_id' => $sp2->id,
            'out_of' => 100,
            'percentage_contribution' => 50,
        ]);
        $this->paper1 = ExamPaper::create([
            'exam_id' => $this->exam->id,
            'subject_paper_id' => $sp1->id,
            'out_of' => 100,
            'percentage_contribution' => 50,
        ]);

        $this->exam->schools()->attach([$this->alpha->id, $this->beta->id]);

        $this->alphaEast = Stream::create(['school_id' => $this->alpha->id, 'form_id' => $this->form->id, 'name' => 'East', 'slug' => 'east']);
        $this->alphaWest = Stream::create(['school_id' => $this->alpha->id, 'form_id' => $this->form->id, 'name' => 'West', 'slug' => 'west']);
        $this->betaNorth = Stream::create(['school_id' => $this->beta->id, 'form_id' => $this->form->id, 'name' => 'North', 'slug' => 'north']);

        // Global standings:
        // Beta B1:  95, 95 -> avg 95 (A, 12 pts)  -> Global Pos 1
        // Alpha A1: 82, 84 -> avg 83 (A, 12 pts)  -> Global Pos 2  (Alice Kamau, East, F)
        // Alpha A2: 76, 76 -> avg 76 (A-, 11 pts) -> Global Pos 3  (Brian Otieno, West, M) — tied with Beta B2!
        // Beta B2:  76, 76 -> avg 76 (A-, 11 pts) -> Global Pos 3
        // Alpha A3: 70, 74 -> avg 72 (B+, 10 pts) -> Global Pos 5  (Carol Wanjiku, East, F) — skips Pos 4!
        // Alpha A4: 50, 50 -> avg 50 (C, 6 pts)   -> Global Pos 6  (Daniel Mwangi, West, M)
        // Alpha INC: 99, NULL -> INCOMPLETE, EXCLUDED!
        $this->seedStudent($this->beta, $this->betaNorth, 'B001', 'Beta Champion', 'M', 95, 95);
        $this->seedStudent($this->alpha, $this->alphaEast, 'A101', 'Alice Kamau', 'F', 82, 84);
        $this->seedStudent($this->alpha, $this->alphaWest, 'A102', 'Brian Otieno', 'M', 76, 76);
        $this->seedStudent($this->beta, $this->betaNorth, 'B002', 'Beta Tied', 'F', 76, 76);
        $this->seedStudent($this->alpha, $this->alphaEast, 'A103', 'Carol Wanjiku', 'F', 70, 74);
        $this->seedStudent($this->alpha, $this->alphaWest, 'A104', 'Daniel Mwangi', 'M', 50, 50);
        $this->seedStudent($this->alpha, $this->alphaEast, 'A999', 'Incomplete Student', 'M', 99, null);

        app(ExamResultSnapshotService::class)->build($this->exam->id, null, 'test_seed');
    }

    private function seedStudent(School $school, Stream $stream, string $adm, string $name, string $gender, ?int $p1, ?int $p2): Student
    {
        $student = Student::create([
            'school_id' => $school->id,
            'form_id' => $this->form->id,
            'stream_id' => $stream->id,
            'admission_number' => $adm,
            'name' => $name,
            'gender' => $gender,
        ]);

        $now = now();
        $marks = [];
        if ($p1 !== null) {
            $marks[] = ['exam_id' => $this->exam->id, 'exam_paper_id' => $this->paper1->id, 'student_id' => $student->id, 'score' => $p1, 'created_at' => $now, 'updated_at' => $now];
        }
        if ($p2 !== null) {
            $marks[] = ['exam_id' => $this->exam->id, 'exam_paper_id' => $this->paper2->id, 'student_id' => $student->id, 'score' => $p2, 'created_at' => $now, 'updated_at' => $now];
        }
        Mark::insert($marks);

        return $student;
    }

    private function mySchoolUrl(): string
    {
        return "/exams/{$this->exam->id}/{$this->exam->slug}/results/my-school";
    }

    public function test_reconciles_with_school_ranking_school_performance_and_overall_student_ranking(): void
    {
        // Even when user tries to spoof ?school_id=beta, ONLY their own school (Alpha) is returned!
        $res = $this->actingAs($this->alphaTeacher)->get("{$this->mySchoolUrl()}?school_id={$this->beta->id}&school={$this->beta->slug}");

        $res->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Results/MySchoolResults')
            ->where('hasSchool', true)
            ->where('school.id', $this->alpha->id)
            ->where('school.name', 'Alpha High')
            // Papers ordered by subject_papers.position (1, 2)
            ->has('results.papers', 2)
            ->where('results.papers.0.name', 'Paper 1')
            ->where('results.papers.1.name', 'Paper 2')
            // Merit list has 4 eligible Alpha students (incomplete A999 excluded, Beta students excluded)
            ->has('results.students.data', 4)
            // Global positions MUST match Overall Student Ranking: 2, 3, 5, 6 (NOT 1, 2, 3, 4!)
            ->where('results.students.data.0.adm', 'A101')
            ->where('results.students.data.0.position', 2)
            ->where('results.students.data.0.avg', 83)
            ->where('results.students.data.0.grade', 'A')
            ->where('results.students.data.1.adm', 'A102')
            ->where('results.students.data.1.position', 3)
            ->where('results.students.data.1.avg', 76)
            ->where('results.students.data.1.grade', 'A-')
            ->where('results.students.data.2.adm', 'A103')
            ->where('results.students.data.2.position', 5)
            ->where('results.students.data.2.avg', 72)
            ->where('results.students.data.2.grade', 'B+')
            ->where('results.students.data.3.adm', 'A104')
            ->where('results.students.data.3.position', 6)
            ->where('results.students.data.3.avg', 50)
            ->where('results.students.data.3.grade', 'C')
        );

        // Raw integer marks ONLY in merit list paper_scores
        $firstScores = $res->viewData('page')['props']['results']['students']['data'][0]['paper_scores'];
        foreach ($firstScores as $score) {
            $this->assertIsInt($score);
        }

        // Cross-check overview against School Ranking
        $schoolRanking = collect(
            $this->actingAs($this->alphaAdmin)
                ->getJson("/exams/{$this->exam->id}/{$this->exam->slug}/results/schools/data")
                ->json('ranking.schools')
        )->firstWhere('school_id', $this->alpha->id);

        $myOverview = $res->viewData('page')['props']['results']['overview'];
        $this->assertSame($schoolRanking['entry'], $myOverview['entry']);
        $this->assertSame($schoolRanking['mean_score'], $myOverview['mean_score']);
        $this->assertSame($schoolRanking['mean_grade'], $myOverview['mean_grade']);

        // Cross-check paper entry & mean against School Performance Analysis
        $schoolPerfPapers = $this->actingAs($this->alphaAdmin)
            ->getJson("/exams/{$this->exam->id}/{$this->exam->slug}/results/schools/{$this->alpha->id}/{$this->alpha->slug}/data")
            ->json('performance.papers');
        $myPapers = $res->viewData('page')['props']['results']['papers'];
        foreach ($myPapers as $i => $paper) {
            $this->assertSame($schoolPerfPapers[$i]['eligible_students_count'], $paper['entry']);
            $this->assertSame($schoolPerfPapers[$i]['mean_score'], $paper['mean_score']);
            $this->assertSame($schoolPerfPapers[$i]['mean_grade'], $paper['mean_grade']);
        }

        // Cross-check student avg, grade, and GLOBAL position against Overall Student Ranking
        $overallRows = collect(
            $this->actingAs($this->alphaTeacher)
                ->getJson("/exams/{$this->exam->id}/{$this->exam->slug}/results/students/data")
                ->json('ranking.data')
        )->keyBy('adm');

        foreach ($res->viewData('page')['props']['results']['students']['data'] as $student) {
            $global = $overallRows->get($student['adm']);
            $this->assertNotNull($global);
            $this->assertSame($global['avg'], $student['avg']);
            $this->assertSame($global['grade'], $student['grade']);
            $this->assertSame($global['position'], $student['position']);
        }

        // Verify Results Index links directly to My School Results
        $this->actingAs($this->alphaTeacher)
            ->get("/exams/{$this->exam->id}/{$this->exam->slug}/results")
            ->assertOk()
            ->assertSee($this->mySchoolUrl());
    }

    public function test_search_filters_and_sorting_preserve_global_positions_and_school_isolation(): void
    {
        // Case-insensitive partial name search — matches Alice Kamau (Pos 2)
        $this->actingAs($this->alphaTeacher)
            ->getJson("{$this->mySchoolUrl()}/data?search=kamau")
            ->assertOk()
            ->assertJsonPath('results.students.meta.total', 1)
            ->assertJsonPath('results.students.data.0.adm', 'A101')
            ->assertJsonPath('results.students.data.0.position', 2);

        // Partial admission search — matches A103 (Pos 5)
        $this->actingAs($this->alphaTeacher)
            ->getJson("{$this->mySchoolUrl()}/data?search=103")
            ->assertOk()
            ->assertJsonPath('results.students.meta.total', 1)
            ->assertJsonPath('results.students.data.0.adm', 'A103')
            ->assertJsonPath('results.students.data.0.position', 5);

        // Searching for Beta's student returns 0 results (school isolation!)
        $this->actingAs($this->alphaTeacher)
            ->getJson("{$this->mySchoolUrl()}/data?search=Champion")
            ->assertOk()
            ->assertJsonPath('results.students.meta.total', 0);

        // Filter by stream=West -> Brian (Global Pos 3) & Daniel (Global Pos 6)
        $this->actingAs($this->alphaTeacher)
            ->getJson("{$this->mySchoolUrl()}/data?stream=West")
            ->assertOk()
            ->assertJsonPath('results.students.meta.total', 2)
            ->assertJsonPath('results.students.data.0.adm', 'A102')
            ->assertJsonPath('results.students.data.0.position', 3)
            ->assertJsonPath('results.students.data.1.adm', 'A104')
            ->assertJsonPath('results.students.data.1.position', 6);

        // Filter by gender=F -> Alice (Pos 2) & Carol (Pos 5)
        $this->actingAs($this->alphaTeacher)
            ->getJson("{$this->mySchoolUrl()}/data?gender=F")
            ->assertOk()
            ->assertJsonPath('results.students.meta.total', 2)
            ->assertJsonPath('results.students.data.0.position', 2)
            ->assertJsonPath('results.students.data.1.position', 5);

        // Filter by grade=B+ -> Carol (Global Pos 5)
        $this->actingAs($this->alphaTeacher)
            ->getJson("{$this->mySchoolUrl()}/data?grade=" . urlencode('B+'))
            ->assertOk()
            ->assertJsonPath('results.students.meta.total', 1)
            ->assertJsonPath('results.students.data.0.adm', 'A103')
            ->assertJsonPath('results.students.data.0.position', 5);

        // Sort by grade DESC -> points descending: A (12), A- (11), B+ (10), C (6)
        $this->actingAs($this->alphaTeacher)
            ->getJson("{$this->mySchoolUrl()}/data?sort=grade&direction=desc")
            ->assertOk()
            ->assertJsonPath('results.students.data.0.grade', 'A')
            ->assertJsonPath('results.students.data.1.grade', 'A-')
            ->assertJsonPath('results.students.data.2.grade', 'B+')
            ->assertJsonPath('results.students.data.3.grade', 'C');

        // Sort by grade ASC -> points ascending: C (6), B+ (10), A- (11), A (12)
        $this->actingAs($this->alphaTeacher)
            ->getJson("{$this->mySchoolUrl()}/data?sort=grade&direction=asc")
            ->assertOk()
            ->assertJsonPath('results.students.data.0.grade', 'C')
            ->assertJsonPath('results.students.data.3.grade', 'A');

        // Sort by avg DESC -> 83, 76, 72, 50
        $this->actingAs($this->alphaTeacher)
            ->getJson("{$this->mySchoolUrl()}/data?sort=avg&direction=desc")
            ->assertOk()
            ->assertJsonPath('results.students.data.0.avg', 83)
            ->assertJsonPath('results.students.data.3.avg', 50);

        // Sort by name DESC -> Daniel, Carol, Brian, Alice
        $this->actingAs($this->alphaTeacher)
            ->getJson("{$this->mySchoolUrl()}/data?sort=name&direction=desc")
            ->assertOk()
            ->assertJsonPath('results.students.data.0.name', 'Daniel Mwangi')
            ->assertJsonPath('results.students.data.3.name', 'Alice Kamau');
    }

    public function test_access_control_missing_school_and_visibility_guards(): void
    {
        // User without school sees friendly notice (no crash, no other school's data)
        $this->actingAs($this->noSchoolUser)
            ->get($this->mySchoolUrl())
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Results/MySchoolResults')
                ->where('hasSchool', false)
                ->where('results', null)
            );
        $this->actingAs($this->noSchoolUser)->getJson("{$this->mySchoolUrl()}/data")->assertStatus(422);

        // Non-participating teacher is forbidden
        $this->actingAs($this->outsiderTeacher)->get($this->mySchoolUrl())->assertForbidden();
        $this->actingAs($this->outsiderTeacher)->getJson("{$this->mySchoolUrl()}/data")->assertForbidden();

        // Super admin whose own assigned school isn't participating sees clear notice (not another school's data)
        $this->actingAs($this->superAdminOutsider)
            ->get($this->mySchoolUrl())
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Results/MySchoolResults')
                ->where('hasSchool', false)
            );

        // admins_only visibility blocks ordinary teacher from participating school
        $this->exam->update(['results_visibility' => 'admins_only']);
        $this->actingAs($this->alphaTeacher)
            ->get($this->mySchoolUrl())
            ->assertRedirect(route('exams.processing', [$this->exam->id, $this->exam->slug]));
        $this->actingAs($this->alphaTeacher)
            ->getJson("{$this->mySchoolUrl()}/data")
            ->assertStatus(423);

        // Participating exam admin still allowed
        $this->actingAs($this->alphaAdmin)->get($this->mySchoolUrl())->assertOk();
    }

    public function test_cache_reuse_invalidation_and_legacy_upgrade(): void
    {
        $service = app(ExamResultSnapshotService::class);
        $v1 = $service->getActiveSnapshotMeta($this->exam);

        $mock = $this->mock(ExamResultService::class);
        $mock->shouldNotReceive('compute');
        $mock->shouldReceive('orderedGradeLabels')->andReturn(['A', 'A-', 'B+', 'B', 'C', 'E']);
        $this->app->forgetInstance(ExamResultSnapshotService::class);

        // Warm cache
        $this->actingAs($this->alphaTeacher)->get($this->mySchoolUrl())->assertOk();

        $metaKey = app(ExamResultSnapshotService::class)->mySchoolMetaCacheKey($this->exam, $this->alpha->id, $v1->version);
        $pageKey = app(ExamResultSnapshotService::class)->mySchoolPageCacheKey($this->exam, $this->alpha->id, $v1->version, 50, 1);
        $this->assertTrue(Cache::store(config('cache.default'))->has($metaKey));
        $this->assertTrue(Cache::store(config('cache.default'))->has($pageKey));

        // Second warm load executes zero marks or snapshot_students queries
        DB::flushQueryLog();
        DB::enableQueryLog();
        $cached = $this->actingAs($this->alphaTeacher)->getJson("{$this->mySchoolUrl()}/data");
        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        $cached->assertOk()->assertJsonPath('results.version', $v1->version);
        foreach ($queries as $q) {
            $this->assertStringNotContainsString('from "marks"', strtolower($q['query']));
            $this->assertStringNotContainsString('exam_result_snapshot_students', strtolower($q['query']));
        }

        // Complete Alpha's incomplete student A999 (99, 99 -> Global Pos 1!) -> invalidates cache
        $this->app->forgetInstance(ExamResultService::class);
        $this->app->forgetInstance(ExamResultSnapshotService::class);

        $inc = Student::where('admission_number', 'A999')->firstOrFail();
        Mark::create([
            'exam_id' => $this->exam->id,
            'exam_paper_id' => $this->paper2->id,
            'student_id' => $inc->id,
            'score' => 99,
        ]);

        $this->assertFalse(Cache::store(config('cache.default'))->has($metaKey));
        $this->assertFalse(Cache::store(config('cache.default'))->has($pageKey));

        $updated = $this->actingAs($this->alphaTeacher)->getJson("{$this->mySchoolUrl()}/data");
        $updated->assertOk()
            ->assertJsonPath('results.overview.entry', 5)
            ->assertJsonPath('results.students.data.0.adm', 'A999')
            ->assertJsonPath('results.students.data.0.position', 1)
            ->assertJsonPath('results.students.data.0.avg', 99);

        $this->assertGreaterThan($v1->version, $updated->json('results.version'));
    }

    public function test_legacy_snapshot_auto_upgrades_for_my_school_results(): void
    {
        ExamResultSnapshot::where('exam_id', $this->exam->id)->delete();
        Cache::store(config('cache.default'))->flush();

        ExamResultSnapshot::create([
            'exam_id' => $this->exam->id,
            'version' => 1,
            'status' => ExamResultSnapshot::STATUS_READY,
            'is_current' => true,
            'trigger_reason' => 'legacy',
            'participating_schools_count' => 2,
            'total_students_count' => 6,
            'male_students_count' => 3,
            'female_students_count' => 3,
            'mean_score' => '10.0000',
            'mean_grade' => 'B+',
            'pass_percentage' => 100.00,
            'paper_performance' => [],
            'school_rankings' => [],
            'student_standings' => [],
            'computed_at' => now(),
        ]);

        $this->actingAs($this->alphaTeacher)
            ->getJson("{$this->mySchoolUrl()}/data")
            ->assertOk()
            ->assertJsonPath('results.version', 2)
            ->assertJsonPath('results.overview.entry', 4)
            ->assertJsonPath('results.students.data.0.adm', 'A101')
            ->assertJsonPath('results.students.data.0.position', 2);
    }

    public function test_stream_analysis_ranks_streams_reconciles_with_school_ranking_and_includes_empty_stream(): void
    {
        // Add an empty stream belonging to Alpha High (0 eligible students)
        Stream::create(['school_id' => $this->alpha->id, 'form_id' => $this->form->id, 'name' => 'South', 'slug' => 'south']);
        // Rebuild snapshot so South stream is captured
        app(ExamResultSnapshotService::class)->build($this->exam->id, null, 'add_empty_stream');

        $res = $this->actingAs($this->alphaTeacher)->get($this->mySchoolUrl());
        $res->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Results/MySchoolResults')
            ->where('results.stream_analysis.grades', ['A', 'A-', 'B+', 'B', 'C', 'E'])
            // Alpha has 3 streams: East (Pos 1), West (Pos 2), South (0 entries, unranked at bottom)
            // Beta's North stream MUST NOT appear!
            ->has('results.stream_analysis.streams', 3)
            // East: Alice (A=12) + Carol (B+=10) => 22 / 2 = 11.0000 (A-)
            ->where('results.stream_analysis.streams.0.name', 'East')
            ->where('results.stream_analysis.streams.0.position', 1)
            ->where('results.stream_analysis.streams.0.has_entries', true)
            ->where('results.stream_analysis.streams.0.entry', 2)
            ->where('results.stream_analysis.streams.0.mean_score', '11.0000')
            ->where('results.stream_analysis.streams.0.mean_grade', 'A-')
            ->where('results.stream_analysis.streams.0.grades', ['A' => 1, 'A-' => 0, 'B+' => 1, 'B' => 0, 'C' => 0, 'E' => 0])
            // West: Brian (A-=11) + Daniel (C=6) => 17 / 2 = 8.5000 (B)
            ->where('results.stream_analysis.streams.1.name', 'West')
            ->where('results.stream_analysis.streams.1.position', 2)
            ->where('results.stream_analysis.streams.1.has_entries', true)
            ->where('results.stream_analysis.streams.1.entry', 2)
            ->where('results.stream_analysis.streams.1.mean_score', '8.5000')
            ->where('results.stream_analysis.streams.1.mean_grade', 'B')
            ->where('results.stream_analysis.streams.1.grades', ['A' => 0, 'A-' => 1, 'B+' => 0, 'B' => 0, 'C' => 1, 'E' => 0])
            // South: 0 entries -> unranked at bottom with zero grades
            ->where('results.stream_analysis.streams.2.name', 'South')
            ->where('results.stream_analysis.streams.2.position', null)
            ->where('results.stream_analysis.streams.2.has_entries', false)
            ->where('results.stream_analysis.streams.2.entry', 0)
            ->where('results.stream_analysis.streams.2.mean_score', '0.0000')
            ->where('results.stream_analysis.streams.2.mean_grade', null)
            ->where('results.stream_analysis.streams.2.grades', ['A' => 0, 'A-' => 0, 'B+' => 0, 'B' => 0, 'C' => 0, 'E' => 0])
        );

        $streamAnalysis = $res->viewData('page')['props']['results']['stream_analysis'];

        // Cross-check directly against School Ranking's Alpha High row
        $schoolRankingRow = collect(
            $this->actingAs($this->alphaAdmin)
                ->getJson("/exams/{$this->exam->id}/{$this->exam->slug}/results/schools/data")
                ->json('ranking.schools')
        )->firstWhere('school_id', $this->alpha->id);

        // Sum of stream entries === school entry
        $sumEntries = array_sum(array_column($streamAnalysis['streams'], 'entry'));
        $this->assertSame($schoolRankingRow['entry'], $sumEntries);
        $this->assertSame($schoolRankingRow['entry'], $streamAnalysis['overall']['entry']);

        // Sum of each grade column across streams === school's grade distribution
        foreach ($streamAnalysis['grades'] as $grade) {
            $gradeSum = array_sum(array_map(fn ($s) => (int) ($s['grades'][$grade] ?? 0), $streamAnalysis['streams']));
            $this->assertSame((int) $schoolRankingRow['grades'][$grade], $gradeSum);
            $this->assertSame($gradeSum, (int) $streamAnalysis['overall']['grades'][$grade]);
        }

        // Weighted aggregate of stream full-precision mean_points === school's overall mean
        $weightedPoints = 0.0;
        foreach ($streamAnalysis['streams'] as $stream) {
            $weightedPoints += ((float) $stream['mean_points']) * (int) $stream['entry'];
        }
        $reconciledMean = number_format($weightedPoints / $sumEntries, 4, '.', '');
        $this->assertSame($schoolRankingRow['mean_score'], $reconciledMean);
        $this->assertSame($schoolRankingRow['mean_score'], $streamAnalysis['overall']['mean_score']);
        $this->assertSame($schoolRankingRow['mean_grade'], $streamAnalysis['overall']['mean_grade']);

        // Beta's North stream must never appear in Alpha's analysis
        $this->assertNotContains('North', array_column($streamAnalysis['streams'], 'name'));
    }

    public function test_stream_analysis_legacy_snapshot_upgrades_and_invalidates_on_mark_change(): void
    {
        $service = app(ExamResultSnapshotService::class);
        $snapshot = $service->getActiveSnapshot($this->exam);

        // Simulate legacy snapshot missing 'grades' & 'position' inside school_rankings[].streams
        $legacySchools = $snapshot->school_rankings;
        foreach ($legacySchools as &$sRow) {
            if (is_array($sRow['streams'] ?? null)) {
                foreach ($sRow['streams'] as &$stRow) {
                    unset($stRow['grades'], $stRow['position'], $stRow['mean_points']);
                }
            }
        }
        unset($sRow, $stRow);

        ExamResultSnapshot::whereKey($snapshot->id)->update(['school_rankings' => $legacySchools]);
        Cache::store(config('cache.default'))->flush();

        // Visiting My School Results auto-upgrades snapshot and populates stream grades & positions
        $upgraded = $this->actingAs($this->alphaTeacher)->getJson("{$this->mySchoolUrl()}/data");
        $upgraded->assertOk()
            ->assertJsonPath('results.stream_analysis.streams.0.name', 'East')
            ->assertJsonPath('results.stream_analysis.streams.0.position', 1)
            ->assertJsonPath('results.stream_analysis.streams.0.grades.A', 1);

        $this->assertGreaterThan($snapshot->version, $upgraded->json('results.version'));
        $oldMetaKey = $service->mySchoolMetaCacheKey($this->exam, $this->alpha->id, $upgraded->json('results.version'));
        $this->assertTrue(Cache::store(config('cache.default'))->has($oldMetaKey));

        // Completing A999 (East, 99/99 -> A=12) updates East entry from 2 to 3 and invalidates cache
        $inc = Student::where('admission_number', 'A999')->firstOrFail();
        Mark::create([
            'exam_id' => $this->exam->id,
            'exam_paper_id' => $this->paper2->id,
            'student_id' => $inc->id,
            'score' => 99,
        ]);

        $this->assertFalse(Cache::store(config('cache.default'))->has($oldMetaKey));

        $afterUpdate = $this->actingAs($this->alphaTeacher)->getJson("{$this->mySchoolUrl()}/data");
        $afterUpdate->assertOk()
            ->assertJsonPath('results.stream_analysis.streams.0.name', 'East')
            ->assertJsonPath('results.stream_analysis.streams.0.entry', 3)
            ->assertJsonPath('results.stream_analysis.streams.0.grades.A', 2)
            ->assertJsonPath('results.stream_analysis.streams.0.mean_score', '11.3333');
    }

    public function test_stale_cached_my_school_meta_without_stream_analysis_refreshes_automatically(): void
    {
        $service = app(ExamResultSnapshotService::class);
        $snapshot = $service->getActiveSnapshotMeta($this->exam);
        $metaKey = $service->mySchoolMetaCacheKey($this->exam, $this->alpha->id, $snapshot->version);

        // Simulate a pre-deploy Redis entry missing the 'stream_analysis' key
        Cache::store(config('cache.default'))->put($metaKey, [
            'version' => (int) $snapshot->version,
            'snapshot_id' => (int) $snapshot->id,
            'computed_at' => $snapshot->computed_at?->toIso8601String(),
            'computed_at_human' => 'just now',
            'overview' => ['school_id' => $this->alpha->id, 'entry' => 4, 'mean_score' => '9.7500', 'mean_grade' => 'B+'],
            'papers' => [],
            'filters' => ['streams' => ['East', 'West'], 'grades' => ['A', 'A-', 'B+', 'B', 'C', 'E'], 'genders' => []],
        ], now()->addHour());

        $res = $this->actingAs($this->alphaTeacher)->getJson("{$this->mySchoolUrl()}/data");
        $res->assertOk()
            ->assertJsonPath('results.stream_analysis.streams.0.name', 'East')
            ->assertJsonPath('results.stream_analysis.streams.1.name', 'West')
            ->assertJsonPath('results.overview.entry', 4);
    }
}
