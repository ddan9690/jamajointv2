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

class TopStudentsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $teacher;
    private User $outsiderTeacher;
    private Exam $exam;
    private Form $form;
    private School $alpha;
    private School $beta;
    private Stream $alphaEast;
    private Stream $betaNorth;
    private ExamPaper $paper1;
    private ExamPaper $paper2;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::store(config('cache.default'))->flush();

        $county = County::forceCreate(['name' => 'Meru']);
        $year = AcademicYear::forceCreate(['name' => '2026', 'is_current' => true]);
        $this->form = Form::create(['name' => 'Form 4', 'slug' => 'form-4', 'level' => 4]);

        $subject = Subject::create([
            'name' => 'Chemistry',
            'slug' => 'chemistry',
            'code' => '233',
            'is_active' => true,
        ]);

        // Create out of position order to verify dynamic ordering
        $sp2 = SubjectPaper::create([
            'subject_id' => $subject->id,
            'name' => 'Paper 2',
            'code' => '233/2',
            'position' => 2,
            'slug' => 'chem-paper-2',
        ]);
        $sp1 = SubjectPaper::create([
            'subject_id' => $subject->id,
            'name' => 'Paper 1',
            'code' => '233/1',
            'position' => 1,
            'slug' => 'chem-paper-1',
        ]);

        $gs = GradingSystem::create([
            'name' => 'Top Test Scale',
            'is_default' => false,
            'is_custom' => true,
        ]);

        Grading::insert([
            ['grading_system_id' => $gs->id, 'grade' => 'A', 'min_score' => 80, 'max_score' => 100, 'points' => 12, 'created_at' => now(), 'updated_at' => now()],
            ['grading_system_id' => $gs->id, 'grade' => 'B', 'min_score' => 60, 'max_score' => 79, 'points' => 9, 'created_at' => now(), 'updated_at' => now()],
            ['grading_system_id' => $gs->id, 'grade' => 'C', 'min_score' => 40, 'max_score' => 59, 'points' => 6, 'created_at' => now(), 'updated_at' => now()],
            ['grading_system_id' => $gs->id, 'grade' => 'E', 'min_score' => 0, 'max_score' => 39, 'points' => 1, 'created_at' => now(), 'updated_at' => now()],
        ]);

        $this->alpha = School::create(['county_id' => $county->id, 'name' => 'Alpha High', 'slug' => 'alpha-high', 'type' => 'mixed']);
        $this->beta = School::create(['county_id' => $county->id, 'name' => 'Beta Academy', 'slug' => 'beta-academy', 'type' => 'mixed']);
        $outsider = School::create(['county_id' => $county->id, 'name' => 'Outsider School', 'slug' => 'outsider-school', 'type' => 'mixed']);

        $this->admin = User::create([
            'name' => 'Super Admin',
            'county_id' => $county->id,
            'school_id' => $this->alpha->id,
            'phone' => '0744000001',
            'email' => 'admin-ts@example.com',
            'password' => 'password',
            'role' => 'super_admin',
            'status' => 'active',
        ]);

        $this->teacher = User::create([
            'name' => 'Alpha Teacher',
            'county_id' => $county->id,
            'school_id' => $this->alpha->id,
            'phone' => '0744000002',
            'email' => 'teacher-ts@example.com',
            'password' => 'password',
            'role' => 'teacher',
            'status' => 'active',
        ]);

        $this->outsiderTeacher = User::create([
            'name' => 'Outsider Teacher',
            'county_id' => $county->id,
            'school_id' => $outsider->id,
            'phone' => '0744000003',
            'email' => 'outsider-ts@example.com',
            'password' => 'password',
            'role' => 'teacher',
            'status' => 'active',
        ]);

        $this->exam = Exam::create([
            'name' => 'County Joint Exam',
            'academic_year_id' => $year->id,
            'form_id' => $this->form->id,
            'subject_id' => $subject->id,
            'grading_system_id' => $gs->id,
            'status' => 'published',
            'results_visibility' => 'public',
            'mark_submission_mode' => 'admins_only',
            'created_by' => $this->admin->id,
            'slug' => 'county-joint-exam',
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
        $this->betaNorth = Stream::create(['school_id' => $this->beta->id, 'form_id' => $this->form->id, 'name' => 'North', 'slug' => 'north']);
    }

    private function topStudentsUrl(): string
    {
        return "/exams/{$this->exam->id}/{$this->exam->slug}/results/top-students";
    }

    private function seedBatch(array $spec): void
    {
        $now = now();
        $students = [];
        foreach ($spec as $item) {
            $students[] = [
                'school_id' => $item['school']->id,
                'form_id' => $this->form->id,
                'stream_id' => $item['stream']->id,
                'admission_number' => $item['adm'],
                'name' => $item['name'],
                'gender' => $item['gender'],
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        foreach (array_chunk($students, 50) as $chunk) {
            Student::insert($chunk);
        }

        $idsByAdm = Student::pluck('id', 'admission_number');
        $marks = [];
        foreach ($spec as $item) {
            $sid = $idsByAdm[$item['adm']];
            if ($item['p1'] !== null) {
                $marks[] = ['exam_id' => $this->exam->id, 'exam_paper_id' => $this->paper1->id, 'student_id' => $sid, 'score' => $item['p1'], 'created_at' => $now, 'updated_at' => $now];
            }
            if ($item['p2'] !== null) {
                $marks[] = ['exam_id' => $this->exam->id, 'exam_paper_id' => $this->paper2->id, 'student_id' => $sid, 'score' => $item['p2'], 'created_at' => $now, 'updated_at' => $now];
            }
        }

        foreach (array_chunk($marks, 100) as $chunk) {
            Mark::insert($chunk);
        }
    }

    public function test_independent_gender_rankings_and_cutoff_ties_for_all_three_tables(): void
    {
        // Build a cohort where:
        // - Top 55 students are ALL FEMALE:
        //     - F01..F49: distinct averages 99..51 (wait: 50..98) -> scores (99,99)..(51,51)? Use (p1+p2)/2 with half-steps!
        //     - Actually: scores 0..100 have 201 half-step averages!
        //     - Top 49 females: sum = 200, 199, ..., 152 (raw_avg = 100.0 down to 76.0)
        //     - Females F50, F51, F52: ALL tied at sum = 151 (raw_avg = 75.5 -> avg 76, grade B)
        //       -> Overall Top 50 MUST include ALL 52 females (49 above + 3 tied at pos 50)!
        //     - Females F53..F55: lower scores (raw_avg 74.0, 73.0, 72.0)
        //     - Also check Female Top 20:
        //       If F01..F19 are unique (sum 200..182) and F20, F21 are tied at sum 181:
        //       Make F01..F19 = 200..182, F20 & F21 = 181, F22..F49 = 180..153, F50..F52 = 151, F53..F55 = 148..146!
        //       Then Top 20 Female MUST return 21 rows (positions 1..19, 20, 20)!
        // - ALL 25 MALE students score BELOW the top 55 females (so NONE appear in Top 50 Overall!):
        //     - M01..M19: sum 140..122 (unique, raw_avg 70.0..61.0)
        //     - M20, M21, M22: ALL tied at sum 121 (raw_avg 60.5 -> avg 61, grade B) -> Top 20 Male MUST return 22 rows!
        //     - M23..M25: sum 110..108
        // - 2 incomplete students (1 female, 1 male) with 100 on P1 and NULL on P2 -> MUST BE EXCLUDED!
        $spec = [];

        for ($i = 1; $i <= 55; $i++) {
            $sum = match (true) {
                $i <= 19 => 201 - $i,          // 200..182
                $i === 20 || $i === 21 => 181, // tie at female #20!
                $i <= 49 => 202 - $i,          // 180..153
                $i >= 50 && $i <= 52 => 151,   // 3-way tie at overall #50!
                default => 201 - $i,           // 148..146
            };
            $p1 = intdiv($sum, 2);
            $p2 = $sum - $p1;
            $spec[] = [
                'school' => $i % 2 === 0 ? $this->beta : $this->alpha,
                'stream' => $i % 2 === 0 ? $this->betaNorth : $this->alphaEast,
                'adm' => sprintf('F%03d', $i),
                'name' => "Female {$i}",
                'gender' => 'F',
                'p1' => $p1,
                'p2' => $p2,
            ];
        }

        for ($i = 1; $i <= 25; $i++) {
            $sum = match (true) {
                $i <= 19 => 141 - $i,          // 140..122
                $i >= 20 && $i <= 22 => 121,   // 3-way tie at male #20!
                default => 133 - $i,           // 110..108
            };
            $p1 = intdiv($sum, 2);
            $p2 = $sum - $p1;
            $spec[] = [
                'school' => $i % 2 === 0 ? $this->alpha : $this->beta,
                'stream' => $i % 2 === 0 ? $this->alphaEast : $this->betaNorth,
                'adm' => sprintf('M%03d', $i),
                'name' => "Male {$i}",
                'gender' => 'M',
                'p1' => $p1,
                'p2' => $p2,
            ];
        }

        // Incomplete high scorers MUST be excluded from every table
        $spec[] = ['school' => $this->alpha, 'stream' => $this->alphaEast, 'adm' => 'INCF', 'name' => 'Incomplete Girl', 'gender' => 'F', 'p1' => 100, 'p2' => null];
        $spec[] = ['school' => $this->beta, 'stream' => $this->betaNorth, 'adm' => 'INCM', 'name' => 'Incomplete Boy', 'gender' => 'M', 'p1' => 100, 'p2' => null];

        $this->seedBatch($spec);

        app(ExamResultSnapshotService::class)->build($this->exam->id, null, 'test_seed');

        $response = $this->actingAs($this->admin)->get($this->topStudentsUrl());

        $response->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Results/TopStudents')
            ->where('exam.name', 'County Joint Exam')
            // Papers dynamically ordered by subject_papers.position (Paper 1, Paper 2)
            ->has('topStudents.papers', 2)
            ->where('topStudents.papers.0.name', 'Paper 1')
            ->where('topStudents.papers.1.name', 'Paper 2')
            // Top 50 Overall: 49 above + 3 tied at pos 50 = 52 rows!
            ->has('topStudents.overall', 52)
            ->where('topStudents.overall.0.row_num', 1)
            ->where('topStudents.overall.0.adm', 'F001')
            ->where('topStudents.overall.0.avg', 100)
            ->where('topStudents.overall.0.grade', 'A')
            ->where('topStudents.overall.0.position', 1)
            ->where('topStudents.overall.49.position', 50)
            ->where('topStudents.overall.50.position', 50)
            ->where('topStudents.overall.51.position', 50)
            ->where('topStudents.overall.49.avg', 76)
            ->where('topStudents.overall.49.grade', 'B')
            // Top 20 Male: ranked INDEPENDENTLY across ALL males (none were in Top 50 Overall!), 19 above + 3 tied at pos 20 = 22 rows!
            ->has('topStudents.male', 22)
            ->where('topStudents.male.0.row_num', 1)
            ->where('topStudents.male.0.adm', 'M001')
            ->where('topStudents.male.0.position', 1)
            ->where('topStudents.male.0.avg', 70)
            ->where('topStudents.male.0.grade', 'B')
            ->where('topStudents.male.19.position', 20)
            ->where('topStudents.male.20.position', 20)
            ->where('topStudents.male.21.position', 20)
            // Top 20 Female: 19 above + 2 tied at pos 20 = 21 rows!
            ->has('topStudents.female', 21)
            ->where('topStudents.female.0.row_num', 1)
            ->where('topStudents.female.0.adm', 'F001')
            ->where('topStudents.female.19.position', 20)
            ->where('topStudents.female.20.position', 20)
        );

        // Raw integer marks ONLY (no individual paper grades)
        $firstScores = $response->viewData('page')['props']['topStudents']['overall'][0]['paper_scores'];
        foreach ($firstScores as $score) {
            $this->assertIsInt($score);
        }

        // Verify incomplete students never appear
        $allAdms = array_merge(
            array_column($response->viewData('page')['props']['topStudents']['overall'], 'adm'),
            array_column($response->viewData('page')['props']['topStudents']['male'], 'adm'),
            array_column($response->viewData('page')['props']['topStudents']['female'], 'adm'),
        );
        $this->assertNotContains('INCF', $allAdms);
        $this->assertNotContains('INCM', $allAdms);

        // Verify Results Index links directly to Top Students
        $this->actingAs($this->admin)
            ->get("/exams/{$this->exam->id}/{$this->exam->slug}/results")
            ->assertOk()
            ->assertSee($this->topStudentsUrl());
    }

    public function test_cache_reuse_invalidation_and_legacy_upgrade(): void
    {
        $this->seedBatch([
            ['school' => $this->alpha, 'stream' => $this->alphaEast, 'adm' => 'M01', 'name' => 'Boy One', 'gender' => 'M', 'p1' => 70, 'p2' => 70],
            ['school' => $this->beta, 'stream' => $this->betaNorth, 'adm' => 'F01', 'name' => 'Girl One', 'gender' => 'F', 'p1' => 80, 'p2' => 80],
            ['school' => $this->alpha, 'stream' => $this->alphaEast, 'adm' => 'M02', 'name' => 'Boy Two', 'gender' => 'M', 'p1' => 95, 'p2' => null],
        ]);

        $service = app(ExamResultSnapshotService::class);
        $v1 = $service->build($this->exam->id, null, 'initial');

        // Mock ExamResultService so any recomputation fails the test
        $mock = $this->mock(ExamResultService::class);
        $mock->shouldNotReceive('compute');
        $this->app->forgetInstance(ExamResultSnapshotService::class);

        // First request populates cache from materialized snapshot table
        $this->actingAs($this->admin)->get($this->topStudentsUrl())->assertOk();
        $cacheKey = app(ExamResultSnapshotService::class)->topStudentsCacheKey($this->exam, $v1->version);
        $this->assertTrue(Cache::store(config('cache.default'))->has($cacheKey));

        // Second request serves strictly from cache (no marks or snapshot_students queries)
        DB::flushQueryLog();
        DB::enableQueryLog();
        $cached = $this->actingAs($this->admin)->getJson("{$this->topStudentsUrl()}/data");
        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        $cached->assertOk()
            ->assertJsonPath('topStudents.version', $v1->version)
            ->assertJsonCount(2, 'topStudents.overall')
            ->assertJsonCount(1, 'topStudents.male')
            ->assertJsonCount(1, 'topStudents.female');

        foreach ($queries as $q) {
            $this->assertStringNotContainsString('from "marks"', strtolower($q['query']));
            $this->assertStringNotContainsString('exam_result_snapshot_students', strtolower($q['query']));
        }

        // Complete Boy Two's mark -> invalidates cache and bumps snapshot version
        $this->app->forgetInstance(ExamResultService::class);
        $this->app->forgetInstance(ExamResultSnapshotService::class);

        $boyTwo = Student::where('admission_number', 'M02')->firstOrFail();
        Mark::create([
            'exam_id' => $this->exam->id,
            'exam_paper_id' => $this->paper2->id,
            'student_id' => $boyTwo->id,
            'score' => 95,
        ]);

        $this->assertFalse(Cache::store(config('cache.default'))->has($cacheKey));

        $updated = $this->actingAs($this->admin)->getJson("{$this->topStudentsUrl()}/data");
        $updated->assertOk()
            ->assertJsonCount(3, 'topStudents.overall')
            ->assertJsonPath('topStudents.overall.0.adm', 'M02')
            ->assertJsonPath('topStudents.overall.0.avg', 95)
            ->assertJsonCount(2, 'topStudents.male')
            ->assertJsonPath('topStudents.male.0.adm', 'M02');

        $this->assertGreaterThan($v1->version, $updated->json('topStudents.version'));
    }

    public function test_legacy_snapshot_upgrades_automatically_for_top_students(): void
    {
        $this->seedBatch([
            ['school' => $this->alpha, 'stream' => $this->alphaEast, 'adm' => 'F01', 'name' => 'Girl One', 'gender' => 'F', 'p1' => 88, 'p2' => 90],
        ]);

        ExamResultSnapshot::where('exam_id', $this->exam->id)->delete();
        Cache::store(config('cache.default'))->flush();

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

        $this->actingAs($this->admin)->getJson("{$this->topStudentsUrl()}/data")
            ->assertOk()
            ->assertJsonPath('topStudents.version', 2)
            ->assertJsonCount(1, 'topStudents.overall')
            ->assertJsonPath('topStudents.overall.0.adm', 'F01')
            ->assertJsonCount(0, 'topStudents.male')
            ->assertJsonCount(1, 'topStudents.female');
    }

    public function test_access_control_and_visibility_guards(): void
    {
        $this->seedBatch([
            ['school' => $this->alpha, 'stream' => $this->alphaEast, 'adm' => 'F01', 'name' => 'Girl One', 'gender' => 'F', 'p1' => 88, 'p2' => 90],
        ]);
        app(ExamResultSnapshotService::class)->build($this->exam->id, null, 'test_seed');

        $this->actingAs($this->teacher)->get($this->topStudentsUrl())->assertOk();
        $this->actingAs($this->outsiderTeacher)->get($this->topStudentsUrl())->assertForbidden();
        $this->actingAs($this->outsiderTeacher)->getJson("{$this->topStudentsUrl()}/data")->assertForbidden();

        $this->exam->update(['results_visibility' => 'admins_only']);
        $this->actingAs($this->teacher)
            ->get($this->topStudentsUrl())
            ->assertRedirect(route('exams.processing', [$this->exam->id, $this->exam->slug]));
        $this->actingAs($this->teacher)
            ->getJson("{$this->topStudentsUrl()}/data")
            ->assertStatus(423);

        $this->actingAs($this->admin)->get($this->topStudentsUrl())->assertOk();
    }
}
