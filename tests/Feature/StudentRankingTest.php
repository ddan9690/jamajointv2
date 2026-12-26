<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\County;
use App\Models\Exam;
use App\Models\ExamPaper;
use App\Models\ExamResultSnapshot;
use App\Models\ExamResultSnapshotStudent;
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

class StudentRankingTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $teacher;
    private User $outsiderTeacher;
    private Exam $exam;
    private Form $form;
    private School $alpha;
    private School $beta;
    private School $outsider;
    private Stream $alphaEast;
    private Stream $betaNorth;
    private ExamPaper $paper1;
    private ExamPaper $paper2;
    private ExamPaper $paper3;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::store(config('cache.default'))->flush();

        $county = County::forceCreate(['name' => 'Nakuru']);
        $year = AcademicYear::forceCreate(['name' => '2026', 'is_current' => true]);
        $this->form = Form::create(['name' => 'Form 4', 'slug' => 'form-4', 'level' => 4]);

        $subject = Subject::create([
            'name' => 'Physics',
            'slug' => 'physics',
            'code' => '232',
            'is_active' => true,
        ]);

        // Deliberately create papers out of position order to verify configured ordering
        $sp3 = SubjectPaper::create([
            'subject_id' => $subject->id,
            'name' => 'Paper 3 (Practical)',
            'code' => '232/3',
            'position' => 3,
            'slug' => 'phy-paper-3',
        ]);
        $sp1 = SubjectPaper::create([
            'subject_id' => $subject->id,
            'name' => 'Paper 1',
            'code' => '232/1',
            'position' => 1,
            'slug' => 'phy-paper-1',
        ]);
        $sp2 = SubjectPaper::create([
            'subject_id' => $subject->id,
            'name' => 'Paper 2',
            'code' => '232/2',
            'position' => 2,
            'slug' => 'phy-paper-2',
        ]);

        // Custom grading system (no hardcoded KCSE assumptions)
        $gs = GradingSystem::create([
            'name' => 'Custom Joint Scale',
            'is_default' => false,
            'is_custom' => true,
        ]);

        Grading::insert([
            ['grading_system_id' => $gs->id, 'grade' => 'A', 'min_score' => 80, 'max_score' => 100, 'points' => 12, 'created_at' => now(), 'updated_at' => now()],
            ['grading_system_id' => $gs->id, 'grade' => 'B+', 'min_score' => 70, 'max_score' => 79, 'points' => 10, 'created_at' => now(), 'updated_at' => now()],
            ['grading_system_id' => $gs->id, 'grade' => 'B', 'min_score' => 60, 'max_score' => 69, 'points' => 9, 'created_at' => now(), 'updated_at' => now()],
            ['grading_system_id' => $gs->id, 'grade' => 'C', 'min_score' => 45, 'max_score' => 59, 'points' => 6, 'created_at' => now(), 'updated_at' => now()],
            ['grading_system_id' => $gs->id, 'grade' => 'D', 'min_score' => 30, 'max_score' => 44, 'points' => 3, 'created_at' => now(), 'updated_at' => now()],
            ['grading_system_id' => $gs->id, 'grade' => 'E', 'min_score' => 0, 'max_score' => 29, 'points' => 1, 'created_at' => now(), 'updated_at' => now()],
        ]);

        $this->alpha = School::create(['county_id' => $county->id, 'name' => 'Alpha High', 'slug' => 'alpha-high', 'type' => 'mixed']);
        $this->beta = School::create(['county_id' => $county->id, 'name' => 'Beta Boys', 'slug' => 'beta-boys', 'type' => 'boys']);
        $this->outsider = School::create(['county_id' => $county->id, 'name' => 'Outsider Academy', 'slug' => 'outsider-academy', 'type' => 'girls']);

        $this->admin = User::create([
            'name' => 'Super Admin',
            'county_id' => $county->id,
            'school_id' => $this->alpha->id,
            'phone' => '0733000001',
            'email' => 'admin-sr@example.com',
            'password' => 'password',
            'role' => 'super_admin',
            'status' => 'active',
        ]);

        $this->teacher = User::create([
            'name' => 'Alpha Teacher',
            'county_id' => $county->id,
            'school_id' => $this->alpha->id,
            'phone' => '0733000002',
            'email' => 'teacher-sr@example.com',
            'password' => 'password',
            'role' => 'teacher',
            'status' => 'active',
        ]);

        $this->outsiderTeacher = User::create([
            'name' => 'Outsider Teacher',
            'county_id' => $county->id,
            'school_id' => $this->outsider->id,
            'phone' => '0733000003',
            'email' => 'outsider-sr@example.com',
            'password' => 'password',
            'role' => 'teacher',
            'status' => 'active',
        ]);

        $this->exam = Exam::create([
            'name' => 'Term 3 Joint Mock',
            'academic_year_id' => $year->id,
            'form_id' => $this->form->id,
            'subject_id' => $subject->id,
            'grading_system_id' => $gs->id,
            'status' => 'published',
            'results_visibility' => 'public',
            'mark_submission_mode' => 'admins_only',
            'created_by' => $this->admin->id,
            'slug' => 'term-3-joint-mock',
        ]);

        // Weighted papers with distinct out_of values: sum(percentage_contribution) = 100
        $this->paper3 = ExamPaper::create([
            'exam_id' => $this->exam->id,
            'subject_paper_id' => $sp3->id,
            'out_of' => 40,
            'percentage_contribution' => 20,
        ]);
        $this->paper1 = ExamPaper::create([
            'exam_id' => $this->exam->id,
            'subject_paper_id' => $sp1->id,
            'out_of' => 80,
            'percentage_contribution' => 40,
        ]);
        $this->paper2 = ExamPaper::create([
            'exam_id' => $this->exam->id,
            'subject_paper_id' => $sp2->id,
            'out_of' => 80,
            'percentage_contribution' => 40,
        ]);

        $this->exam->schools()->attach([$this->alpha->id, $this->beta->id]);

        $this->alphaEast = Stream::create(['school_id' => $this->alpha->id, 'form_id' => $this->form->id, 'name' => 'East', 'slug' => 'east']);
        $this->betaNorth = Stream::create(['school_id' => $this->beta->id, 'form_id' => $this->form->id, 'name' => 'North', 'slug' => 'north']);
    }

    private function rankingUrl(): string
    {
        return "/exams/{$this->exam->id}/{$this->exam->slug}/results/students";
    }

    private function seedStudentWithMarks(
        School $school,
        Stream $stream,
        string $adm,
        string $name,
        string $gender,
        ?int $p1,
        ?int $p2,
        ?int $p3,
    ): Student {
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
        if ($p3 !== null) {
            $marks[] = ['exam_id' => $this->exam->id, 'exam_paper_id' => $this->paper3->id, 'student_id' => $student->id, 'score' => $p3, 'created_at' => $now, 'updated_at' => $now];
        }
        if (! empty($marks)) {
            Mark::insert($marks);
        }

        return $student;
    }

    public function test_competition_ranking_full_precision_rounding_raw_marks_and_paper_order(): void
    {
        // Note: each mark contribution:
        // P1 = (score/80)*40 = score * 0.5
        // P2 = (score/80)*40 = score * 0.5
        // P3 = (score/40)*20 = score * 0.5
        // So overallPct = (P1 + P2 + P3) * 0.5
        //
        // S1: 60,60,39 => raw=79.5 -> avg=80 (A)   -> Pos 1
        // S2: 60,60,38 => raw=79.0 -> avg=79 (B+)  -> Pos 2 (exact tie with S3)
        // S3: 59,59,40 => raw=79.0 -> avg=79 (B+)  -> Pos 2 (exact tie with S2)
        // S4: 60,60,37 => raw=78.5 -> avg=79 (B+)  -> Pos 4 (DIFFERENT raw_avg from S2/S3 even though both round to 79! Competition rank skips 3!)
        // S5: 40,40,40 => raw=60.0 -> avg=60 (B)   -> Pos 5 (exact tie with S6)
        // S6: 45,35,40 => raw=60.0 -> avg=60 (B)   -> Pos 5
        // S7: 20,20,20 => raw=30.0 -> avg=30 (D)   -> Pos 7 (skips 6!)
        // Incomplete: 80,80,NULL -> EXCLUDED!
        $this->seedStudentWithMarks($this->alpha, $this->alphaEast, 'A1', 'Top Student', 'F', 60, 60, 39);
        $this->seedStudentWithMarks($this->alpha, $this->alphaEast, 'A2', 'Tie Two A', 'M', 60, 60, 38);
        $this->seedStudentWithMarks($this->beta, $this->betaNorth, 'B1', 'Tie Two B', 'F', 59, 59, 40);
        $this->seedStudentWithMarks($this->beta, $this->betaNorth, 'B2', 'Rounded Same 79', 'M', 60, 60, 37);
        $this->seedStudentWithMarks($this->alpha, $this->alphaEast, 'A3', 'Tie Five A', 'F', 40, 40, 40);
        $this->seedStudentWithMarks($this->beta, $this->betaNorth, 'B3', 'Tie Five B', 'M', 45, 35, 40);
        $this->seedStudentWithMarks($this->beta, $this->betaNorth, 'B4', 'Rank Seven', 'M', 20, 20, 20);
        $this->seedStudentWithMarks($this->alpha, $this->alphaEast, 'INC', 'Incomplete Student', 'M', 80, 80, null);

        app(ExamResultSnapshotService::class)->build($this->exam->id, null, 'test_seed');

        $response = $this->actingAs($this->admin)->get($this->rankingUrl());

        $response->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Results/StudentRanking')
            ->where('exam.name', 'Term 3 Joint Mock')
            ->where('exam.year', '2026')
            ->where('exam.form', 'Form 4')
            // Dynamic paper columns ordered by subject_papers.position (1, 2, 3)
            ->has('ranking.papers', 3)
            ->where('ranking.papers.0.name', 'Paper 1')
            ->where('ranking.papers.1.name', 'Paper 2')
            ->where('ranking.papers.2.name', 'Paper 3 (Practical)')
            // Total eligible excludes incomplete student
            ->where('ranking.meta.total', 7)
            ->where('ranking.meta.per_page', 100)
            ->has('ranking.data', 7)
            // Pos 1: raw 79.5 -> avg 80 -> A
            ->where('ranking.data.0.row_num', 1)
            ->where('ranking.data.0.adm', 'A1')
            ->where('ranking.data.0.school', 'Alpha High')
            ->where('ranking.data.0.stream', 'East')
            ->where('ranking.data.0.gender', 'F')
            ->where('ranking.data.0.paper_scores.' . $this->paper1->id, 60)
            ->where('ranking.data.0.paper_scores.' . $this->paper2->id, 60)
            ->where('ranking.data.0.paper_scores.' . $this->paper3->id, 39)
            ->where('ranking.data.0.avg', 80)
            ->where('ranking.data.0.grade', 'A')
            ->where('ranking.data.0.position', 1)
            // Pos 2 (tie): A2 & B1 both raw 79.0
            ->where('ranking.data.1.adm', 'A2')
            ->where('ranking.data.1.position', 2)
            ->where('ranking.data.1.avg', 79)
            ->where('ranking.data.1.grade', 'B+')
            ->where('ranking.data.2.adm', 'B1')
            ->where('ranking.data.2.position', 2)
            ->where('ranking.data.2.avg', 79)
            // Pos 4 (NOT tied with Pos 2 despite rounding to 79!)
            ->where('ranking.data.3.row_num', 4)
            ->where('ranking.data.3.adm', 'B2')
            ->where('ranking.data.3.avg', 79)
            ->where('ranking.data.3.position', 4)
            // Pos 5 (tie)
            ->where('ranking.data.4.position', 5)
            ->where('ranking.data.5.position', 5)
            // Pos 7 (skips 6)
            ->where('ranking.data.6.row_num', 7)
            ->where('ranking.data.6.adm', 'B4')
            ->where('ranking.data.6.avg', 30)
            ->where('ranking.data.6.grade', 'D')
            ->where('ranking.data.6.position', 7)
        );

        // Verify paper_scores contains raw integer marks ONLY (never nested grade objects)
        $firstRowScores = $response->viewData('page')['props']['ranking']['data'][0]['paper_scores'];
        foreach ($firstRowScores as $score) {
            $this->assertIsInt($score);
        }

        // Verify Results Index links directly to Overall Student Ranking
        $this->actingAs($this->admin)
            ->get("/exams/{$this->exam->id}/{$this->exam->slug}/results")
            ->assertOk()
            ->assertSee($this->rankingUrl());
    }

    public function test_pagination_100_per_page_and_ties_across_page_boundaries(): void
    {
        $now = now();
        $studentRows = [];
        // 105 eligible students + 5 incomplete students
        for ($i = 1; $i <= 110; $i++) {
            $school = $i % 2 === 0 ? $this->beta : $this->alpha;
            $stream = $i % 2 === 0 ? $this->betaNorth : $this->alphaEast;
            $studentRows[] = [
                'school_id' => $school->id,
                'form_id' => $this->form->id,
                'stream_id' => $stream->id,
                'admission_number' => sprintf('S%04d', $i),
                'name' => "Student {$i}",
                'gender' => $i % 2 === 0 ? 'F' : 'M',
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }
        Student::insert($studentRows);

        $students = Student::orderBy('admission_number')->get();
        $markRows = [];
        foreach ($students as $idx => $student) {
            $n = $idx + 1;
            if ($n > 105) {
                // Incomplete (missing paper 3) -> excluded
                $markRows[] = ['exam_id' => $this->exam->id, 'exam_paper_id' => $this->paper1->id, 'student_id' => $student->id, 'score' => 80, 'created_at' => $now, 'updated_at' => $now];
                $markRows[] = ['exam_id' => $this->exam->id, 'exam_paper_id' => $this->paper2->id, 'student_id' => $student->id, 'score' => 80, 'created_at' => $now, 'updated_at' => $now];
                continue;
            }

            if ($n <= 98) {
                // Distinctly higher scores (raw_avg: 80.0 - n * 0.0 -> wait, use p1/p2/p3 strictly descending)
                // Let score sum vary: top 98 all have sum > 100
                $score1 = 79;
                $score2 = 79;
                $score3 = 40 - intdiv($n - 1, 3); // >= 8
            } elseif ($n >= 99 && $n <= 102) {
                // 4-way tie SPANNING page 1 -> page 2 boundary! (rows 99, 100 on page 1; rows 101, 102 on page 2)
                $score1 = 30;
                $score2 = 30;
                $score3 = 10;
            } else {
                // Rows 103, 104, 105 strictly lower -> MUST start at position 103 (skipping 100, 101, 102)!
                $score1 = 20;
                $score2 = 20;
                $score3 = 10 - ($n - 103);
            }

            $markRows[] = ['exam_id' => $this->exam->id, 'exam_paper_id' => $this->paper1->id, 'student_id' => $student->id, 'score' => $score1, 'created_at' => $now, 'updated_at' => $now];
            $markRows[] = ['exam_id' => $this->exam->id, 'exam_paper_id' => $this->paper2->id, 'student_id' => $student->id, 'score' => $score2, 'created_at' => $now, 'updated_at' => $now];
            $markRows[] = ['exam_id' => $this->exam->id, 'exam_paper_id' => $this->paper3->id, 'student_id' => $student->id, 'score' => $score3, 'created_at' => $now, 'updated_at' => $now];
        }

        foreach (array_chunk($markRows, 100) as $chunk) {
            Mark::insert($chunk);
        }

        app(ExamResultSnapshotService::class)->build($this->exam->id, null, 'test_seed');

        // Page 1: strictly 100 rows even if client asks for per_page=9999
        $p1 = $this->actingAs($this->admin)->getJson("{$this->rankingUrl()}/data?page=1&per_page=9999");
        $p1->assertOk()
            ->assertJsonPath('ranking.meta.current_page', 1)
            ->assertJsonPath('ranking.meta.per_page', 100)
            ->assertJsonPath('ranking.meta.last_page', 2)
            ->assertJsonPath('ranking.meta.total', 105)
            ->assertJsonPath('ranking.meta.from', 1)
            ->assertJsonPath('ranking.meta.to', 100)
            ->assertJsonPath('ranking.meta.has_prev', false)
            ->assertJsonPath('ranking.meta.has_next', true)
            ->assertJsonCount(100, 'ranking.data');

        $p1Data = $p1->json('ranking.data');
        $this->assertSame(1, $p1Data[0]['row_num']);
        $this->assertSame(100, $p1Data[99]['row_num']);
        $this->assertSame(99, $p1Data[98]['position']);
        $this->assertSame(99, $p1Data[99]['position']);

        // Page 2: remaining 5 rows, sequential # 101..105, global tie continues at Pos 99, next jumps to Pos 103
        $p2 = $this->actingAs($this->admin)->getJson("{$this->rankingUrl()}/data?page=2");
        $p2->assertOk()
            ->assertJsonPath('ranking.meta.current_page', 2)
            ->assertJsonPath('ranking.meta.from', 101)
            ->assertJsonPath('ranking.meta.to', 105)
            ->assertJsonPath('ranking.meta.has_prev', true)
            ->assertJsonPath('ranking.meta.has_next', false)
            ->assertJsonCount(5, 'ranking.data');

        $p2Data = $p2->json('ranking.data');
        $this->assertSame([101, 102, 103, 104, 105], array_column($p2Data, 'row_num'));
        $this->assertSame([99, 99, 103, 104, 105], array_column($p2Data, 'position'));

        // Zero duplicate students across all pages
        $allIds = array_merge(array_column($p1Data, 'student_id'), array_column($p2Data, 'student_id'));
        $this->assertCount(105, array_unique($allIds));
    }

    public function test_snapshot_reuse_cache_hit_and_invalidation_on_mark_update(): void
    {
        $s1 = $this->seedStudentWithMarks($this->alpha, $this->alphaEast, 'A1', 'Alice', 'F', 60, 60, 30);
        $s2 = $this->seedStudentWithMarks($this->beta, $this->betaNorth, 'B1', 'Bob', 'M', 80, 80, null); // incomplete

        $service = app(ExamResultSnapshotService::class);
        $v1 = $service->build($this->exam->id, null, 'initial');

        // Snapshot metadata row does NOT persist huge student_standings JSON blob
        $this->assertNull($v1->student_standings);
        $this->assertSame(1, ExamResultSnapshotStudent::where('snapshot_id', $v1->id)->count());

        // Mock ExamResultService so any recomputation fails the test
        $mock = $this->mock(ExamResultService::class);
        $mock->shouldNotReceive('compute');
        $this->app->forgetInstance(ExamResultSnapshotService::class);

        // First request warms meta + page 1 cache from materialized table
        $this->actingAs($this->admin)->get($this->rankingUrl())->assertOk();

        $metaKey = app(ExamResultSnapshotService::class)->studentRankingMetaCacheKey($this->exam, $v1->version);
        $page1Key = app(ExamResultSnapshotService::class)->studentRankingPageCacheKey($this->exam, $v1->version, 1);
        $this->assertTrue(Cache::store(config('cache.default'))->has($metaKey));
        $this->assertTrue(Cache::store(config('cache.default'))->has($page1Key));

        // Second request serves strictly from cache with zero marks queries
        DB::flushQueryLog();
        DB::enableQueryLog();
        $cachedRes = $this->actingAs($this->admin)->getJson("{$this->rankingUrl()}/data?page=1");
        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        $cachedRes->assertOk()
            ->assertJsonPath('ranking.version', $v1->version)
            ->assertJsonPath('ranking.meta.total', 1);

        foreach ($queries as $q) {
            $this->assertStringNotContainsString('from "marks"', strtolower($q['query']));
            $this->assertStringNotContainsString('exam_result_snapshot_students', strtolower($q['query']));
        }

        // Now complete Bob's missing paper 3 -> triggers MarkObserver invalidation
        $this->app->forgetInstance(ExamResultService::class);
        $this->app->forgetInstance(ExamResultSnapshotService::class);

        Mark::create([
            'exam_id' => $this->exam->id,
            'exam_paper_id' => $this->paper3->id,
            'student_id' => $s2->id,
            'score' => 40,
        ]);

        $this->assertFalse(Cache::store(config('cache.default'))->has($metaKey));
        $this->assertFalse(Cache::store(config('cache.default'))->has($page1Key));

        $updated = $this->actingAs($this->admin)->getJson("{$this->rankingUrl()}/data?page=1");
        $updated->assertOk()
            ->assertJsonPath('ranking.meta.total', 2)
            ->assertJsonPath('ranking.data.0.student_id', $s2->id)
            ->assertJsonPath('ranking.data.0.position', 1)
            ->assertJsonPath('ranking.data.0.avg', 100)
            ->assertJsonPath('ranking.data.1.student_id', $s1->id)
            ->assertJsonPath('ranking.data.1.position', 2);

        $this->assertGreaterThan($v1->version, $updated->json('ranking.version'));
    }

    public function test_legacy_snapshot_without_materialized_rows_upgrades_automatically(): void
    {
        $this->seedStudentWithMarks($this->alpha, $this->alphaEast, 'A1', 'Alice', 'F', 80, 80, 40);

        ExamResultSnapshot::where('exam_id', $this->exam->id)->delete();
        Cache::store(config('cache.default'))->flush();

        // Simulate pre-migration snapshot with total_students_count = 1 but NO rows in exam_result_snapshot_students
        ExamResultSnapshot::create([
            'exam_id' => $this->exam->id,
            'version' => 1,
            'status' => ExamResultSnapshot::STATUS_READY,
            'is_current' => true,
            'trigger_reason' => 'legacy',
            'participating_schools_count' => 2,
            'total_students_count' => 1,
            'male_students_count' => 0,
            'female_students_count' => 1,
            'mean_score' => '12.0000',
            'mean_grade' => 'A',
            'pass_percentage' => 100.00,
            'paper_performance' => [],
            'school_rankings' => [],
            'student_standings' => [],
            'computed_at' => now(),
        ]);

        $res = $this->actingAs($this->admin)->getJson("{$this->rankingUrl()}/data");
        $res->assertOk()
            ->assertJsonPath('ranking.version', 2)
            ->assertJsonPath('ranking.meta.total', 1)
            ->assertJsonPath('ranking.data.0.adm', 'A1')
            ->assertJsonPath('ranking.data.0.avg', 100)
            ->assertJsonPath('ranking.data.0.position', 1);

        $this->assertSame(1, ExamResultSnapshotStudent::count());
    }

    public function test_access_control_and_visibility_guards(): void
    {
        $this->seedStudentWithMarks($this->alpha, $this->alphaEast, 'A1', 'Alice', 'F', 80, 80, 40);
        app(ExamResultSnapshotService::class)->build($this->exam->id, null, 'test_seed');

        // Public exam: participating teacher allowed
        $this->actingAs($this->teacher)->get($this->rankingUrl())->assertOk();
        $this->actingAs($this->teacher)->getJson("{$this->rankingUrl()}/data")->assertOk();

        // Non-participating school teacher forbidden
        $this->actingAs($this->outsiderTeacher)->get($this->rankingUrl())->assertForbidden();
        $this->actingAs($this->outsiderTeacher)->getJson("{$this->rankingUrl()}/data")->assertForbidden();

        // admins_only blocks normal teacher
        $this->exam->update(['results_visibility' => 'admins_only']);
        $this->actingAs($this->teacher)
            ->get($this->rankingUrl())
            ->assertRedirect(route('exams.processing', [$this->exam->id, $this->exam->slug]));
        $this->actingAs($this->teacher)
            ->getJson("{$this->rankingUrl()}/data")
            ->assertStatus(423);

        // Super admin still allowed
        $this->actingAs($this->admin)->get($this->rankingUrl())->assertOk();
    }
}
