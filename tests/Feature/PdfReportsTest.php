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
use App\Models\PdfReportGeneration;
use App\Models\School;
use App\Models\Stream;
use App\Models\Student;
use App\Models\Subject;
use App\Models\SubjectPaper;
use App\Models\User;
use App\Services\ExamResultSnapshotService;
use App\Services\Pdf\PdfBrandingService;
use App\Services\Pdf\PdfReportStorageService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use setasign\Fpdi\Fpdi;
use Tests\TestCase;

class PdfReportsTest extends TestCase
{
    use RefreshDatabase;

    private User $alphaAdmin;
    private User $alphaTeacher;
    private User $betaTeacher;
    private User $outsiderTeacher;
    private Exam $exam;
    private School $alpha;
    private School $beta;
    private ExamPaper $paper1;
    private ExamPaper $paper2;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::store(config('cache.default'))->flush();
        Storage::fake('local');
        Storage::fake('public');

        $county = County::forceCreate(['name' => 'Kiambu']);
        $year = AcademicYear::forceCreate(['name' => '2027', 'is_current' => true]);
        $form = Form::create(['name' => 'Form 4', 'slug' => 'form-4', 'level' => 4]);
        $subject = Subject::create(['name' => 'English', 'slug' => 'english', 'code' => '101', 'is_active' => true]);

        $sp1 = SubjectPaper::create(['subject_id' => $subject->id, 'name' => 'Paper 1', 'code' => '101/1', 'position' => 1, 'slug' => 'eng-p1']);
        $sp2 = SubjectPaper::create(['subject_id' => $subject->id, 'name' => 'Paper 2', 'code' => '101/2', 'position' => 2, 'slug' => 'eng-p2']);

        $gs = GradingSystem::create(['name' => 'KCSE Standard', 'is_default' => true, 'is_custom' => false]);
        Grading::insert([
            ['grading_system_id' => $gs->id, 'grade' => 'A', 'min_score' => 80, 'max_score' => 100, 'points' => 12, 'created_at' => now(), 'updated_at' => now()],
            ['grading_system_id' => $gs->id, 'grade' => 'B', 'min_score' => 60, 'max_score' => 79, 'points' => 9, 'created_at' => now(), 'updated_at' => now()],
            ['grading_system_id' => $gs->id, 'grade' => 'C', 'min_score' => 45, 'max_score' => 59, 'points' => 6, 'created_at' => now(), 'updated_at' => now()],
            ['grading_system_id' => $gs->id, 'grade' => 'E', 'min_score' => 0, 'max_score' => 44, 'points' => 1, 'created_at' => now(), 'updated_at' => now()],
        ]);

        $this->alpha = School::create(['county_id' => $county->id, 'name' => 'Alpha High', 'slug' => 'alpha-high', 'type' => 'mixed']);
        $this->beta = School::create(['county_id' => $county->id, 'name' => 'Beta Boys', 'slug' => 'beta-boys', 'type' => 'boys']);
        $outsider = School::create(['county_id' => $county->id, 'name' => 'Outsider School', 'slug' => 'outsider-school', 'type' => 'mixed']);

        $this->alphaAdmin = User::create([
            'name' => 'Alpha Admin',
            'county_id' => $county->id,
            'school_id' => $this->alpha->id,
            'phone' => '0777000001',
            'email' => 'alpha-pdf-admin@example.com',
            'password' => 'password',
            'role' => 'exam_admin',
            'status' => 'active',
        ]);

        $this->alphaTeacher = User::create([
            'name' => 'Alpha Teacher',
            'county_id' => $county->id,
            'school_id' => $this->alpha->id,
            'phone' => '0777000002',
            'email' => 'alpha-pdf-teacher@example.com',
            'password' => 'password',
            'role' => 'teacher',
            'status' => 'active',
        ]);

        $this->betaTeacher = User::create([
            'name' => 'Beta Teacher',
            'county_id' => $county->id,
            'school_id' => $this->beta->id,
            'phone' => '0777000003',
            'email' => 'beta-pdf-teacher@example.com',
            'password' => 'password',
            'role' => 'teacher',
            'status' => 'active',
        ]);

        $this->outsiderTeacher = User::create([
            'name' => 'Outsider Teacher',
            'county_id' => $county->id,
            'school_id' => $outsider->id,
            'phone' => '0777000004',
            'email' => 'outsider-pdf-teacher@example.com',
            'password' => 'password',
            'role' => 'teacher',
            'status' => 'active',
        ]);

        // Store a tiny valid 1x1 PNG logo on public disk
        $tinyPng = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==');
        Storage::disk('public')->put('exam-logos/spark-logo.png', $tinyPng);

        $this->exam = Exam::create([
            'name' => 'Spark Joint Examinations',
            'exam_logo' => 'exam-logos/spark-logo.png',
            'academic_year_id' => $year->id,
            'form_id' => $form->id,
            'subject_id' => $subject->id,
            'grading_system_id' => $gs->id,
            'status' => 'published',
            'results_visibility' => 'public',
            'mark_submission_mode' => 'admins_only',
            'created_by' => $this->alphaAdmin->id,
            'slug' => 'spark-joint-examinations',
        ]);

        $this->paper1 = ExamPaper::create(['exam_id' => $this->exam->id, 'subject_paper_id' => $sp1->id, 'out_of' => 100, 'percentage_contribution' => 50]);
        $this->paper2 = ExamPaper::create(['exam_id' => $this->exam->id, 'subject_paper_id' => $sp2->id, 'out_of' => 100, 'percentage_contribution' => 50]);
        $this->exam->schools()->attach([$this->alpha->id, $this->beta->id]);

        $east = Stream::create(['school_id' => $this->alpha->id, 'form_id' => $form->id, 'name' => 'East', 'slug' => 'east']);
        $north = Stream::create(['school_id' => $this->beta->id, 'form_id' => $form->id, 'name' => 'North', 'slug' => 'north']);

        $s1 = Student::create(['school_id' => $this->beta->id, 'form_id' => $form->id, 'stream_id' => $north->id, 'admission_number' => 'B1', 'name' => 'Beta Top', 'gender' => 'M']);
        $s2 = Student::create(['school_id' => $this->alpha->id, 'form_id' => $form->id, 'stream_id' => $east->id, 'admission_number' => 'A1', 'name' => 'Alice Kamau', 'gender' => 'F']);
        $s3 = Student::create(['school_id' => $this->alpha->id, 'form_id' => $form->id, 'stream_id' => $east->id, 'admission_number' => 'A2', 'name' => 'Brian Otieno', 'gender' => 'M']);

        Mark::insert([
            ['exam_id' => $this->exam->id, 'exam_paper_id' => $this->paper1->id, 'student_id' => $s1->id, 'score' => 92, 'created_at' => now(), 'updated_at' => now()],
            ['exam_id' => $this->exam->id, 'exam_paper_id' => $this->paper2->id, 'student_id' => $s1->id, 'score' => 90, 'created_at' => now(), 'updated_at' => now()],
            ['exam_id' => $this->exam->id, 'exam_paper_id' => $this->paper1->id, 'student_id' => $s2->id, 'score' => 84, 'created_at' => now(), 'updated_at' => now()],
            ['exam_id' => $this->exam->id, 'exam_paper_id' => $this->paper2->id, 'student_id' => $s2->id, 'score' => 86, 'created_at' => now(), 'updated_at' => now()],
            ['exam_id' => $this->exam->id, 'exam_paper_id' => $this->paper1->id, 'student_id' => $s3->id, 'score' => 50, 'created_at' => now(), 'updated_at' => now()],
            ['exam_id' => $this->exam->id, 'exam_paper_id' => $this->paper2->id, 'student_id' => $s3->id, 'score' => 54, 'created_at' => now(), 'updated_at' => now()],
        ]);

        app(ExamResultSnapshotService::class)->build($this->exam->id, null, 'test_seed');
    }

    private function pdfBase(): string
    {
        return "/exams/{$this->exam->id}/{$this->exam->slug}/results/pdf";
    }

    public function test_logo_resolution_returns_data_uri_when_present_and_null_when_missing(): void
    {
        $branding = app(PdfBrandingService::class);
        $uri = $branding->resolveLogoDataUri($this->exam);
        $this->assertNotNull($uri);
        $this->assertStringStartsWith('data:image/png;base64,', $uri);

        $this->exam->exam_logo = 'exam-logos/does-not-exist.png';
        $this->assertNull($branding->resolveLogoDataUri($this->exam));

        $this->exam->exam_logo = '../../etc/passwd';
        $this->assertNull($branding->resolveLogoDataUri($this->exam));

        $this->exam->exam_logo = null;
        $this->assertNull($branding->resolveLogoDataUri($this->exam));
    }

    public function test_results_index_dropdown_has_exact_order_and_no_zip_option(): void
    {
        $res = $this->actingAs($this->alphaTeacher)
            ->get("/exams/{$this->exam->id}/{$this->exam->slug}/results")
            ->assertOk();

        $html = $res->getContent();
        $posAll = strpos($html, 'Download All Reports (PDF)');
        $posSchools = strpos($html, 'School Ranking (PDF)');
        $posMySchool = strpos($html, 'My School Results (PDF)');
        $posOverall = strpos($html, 'Overall Student Ranking (PDF)');
        $posTop = strpos($html, 'Top Students (PDF)');

        $this->assertNotFalse($posAll);
        $this->assertNotFalse($posSchools);
        $this->assertNotFalse($posMySchool);
        $this->assertNotFalse($posOverall);
        $this->assertNotFalse($posTop);

        $this->assertTrue($posAll < $posSchools);
        $this->assertTrue($posSchools < $posMySchool);
        $this->assertTrue($posMySchool < $posOverall);
        $this->assertTrue($posOverall < $posTop);
        $this->assertStringNotContainsString('ZIP', strtoupper($html));
    }

    public function test_all_four_standalone_pdfs_and_combined_mixed_orientation_pdf_generate_cleanly(): void
    {
        // 1. Standalone School Ranking PDF
        $sr = $this->actingAs($this->alphaTeacher)->postJson("{$this->pdfBase()}/school-ranking")->assertOk();
        $sr->assertJsonPath('status', 'completed')->assertJsonPath('progress', 100);
        $srDownload = $this->actingAs($this->alphaTeacher)->get($sr->json('download_url'))->assertOk();
        $srDownload->assertHeader('Content-Type', 'application/pdf');
        $srFile = app(PdfReportStorageService::class)->absolutePath(PdfReportGeneration::findOrFail($sr->json('id'))->file_path);
        $this->assertStringStartsWith('%PDF-', (string) file_get_contents($srFile));

        // 2. Standalone My School Results PDF (ignores spoofed school_id)
        $ms = $this->actingAs($this->alphaTeacher)->postJson("{$this->pdfBase()}/my-school?school_id={$this->beta->id}")->assertOk();
        $ms->assertJsonPath('status', 'completed');
        $msGen = PdfReportGeneration::findOrFail($ms->json('id'));
        $this->assertSame($this->alpha->id, $msGen->school_id);
        $this->assertGreaterThanOrEqual(3, $msGen->page_count); // Summary + Detailed Streams + Merit List

        // 3. Standalone Overall Student Ranking PDF (mandatory landscape)
        $os = $this->actingAs($this->alphaTeacher)->postJson("{$this->pdfBase()}/overall-students")->assertOk();
        $os->assertJsonPath('status', 'completed');
        $osFile = app(PdfReportStorageService::class)->absolutePath(PdfReportGeneration::findOrFail($os->json('id'))->file_path);
        $fpdi = new Fpdi();
        $osPageCount = $fpdi->setSourceFile($osFile);
        $this->assertGreaterThanOrEqual(1, $osPageCount);
        $osSize = $fpdi->getTemplateSize($fpdi->importPage(1));
        $this->assertSame('L', $osSize['orientation']);

        // 4. Standalone Top Students PDF
        $ts = $this->actingAs($this->alphaTeacher)->postJson("{$this->pdfBase()}/top-students")->assertOk();
        $ts->assertJsonPath('status', 'completed');
        $this->assertGreaterThanOrEqual(3, (int) $ts->json('page_count')); // Top 50, Top 20 M, Top 20 F

        // 5. Combined "Download All Reports (PDF)" — ONE single PDF containing mixed Portrait + Landscape pages!
        $all = $this->actingAs($this->alphaTeacher)->postJson("{$this->pdfBase()}/all")->assertOk();
        $all->assertJsonPath('status', 'completed')->assertJsonPath('report_type', PdfReportGeneration::TYPE_ALL_REPORTS);
        $this->assertStringEndsWith('.pdf', (string) $all->json('file_name'));

        $allDownload = $this->actingAs($this->alphaTeacher)->get($all->json('download_url'))->assertOk();
        $allDownload->assertHeader('Content-Type', 'application/pdf');

        $allFile = app(PdfReportStorageService::class)->absolutePath(PdfReportGeneration::findOrFail($all->json('id'))->file_path);
        $this->assertStringStartsWith('%PDF-', (string) file_get_contents($allFile));

        $mergedFpdi = new Fpdi();
        $totalPages = $mergedFpdi->setSourceFile($allFile);
        $this->assertSame((int) $all->json('page_count'), $totalPages);
        $this->assertGreaterThanOrEqual(7, $totalPages);

        $orientations = [];
        for ($p = 1; $p <= $totalPages; $p++) {
            $orientations[] = $mergedFpdi->getTemplateSize($mergedFpdi->importPage($p))['orientation'];
        }
        $this->assertContains('P', $orientations, 'Combined PDF must contain Portrait sections.');
        $this->assertContains('L', $orientations, 'Combined PDF must contain Landscape sections.');
    }

    public function test_duplicate_request_reuse_and_invalidation_on_snapshot_bump(): void
    {
        $first = $this->actingAs($this->alphaTeacher)->postJson("{$this->pdfBase()}/school-ranking")->assertOk();
        $second = $this->actingAs($this->alphaTeacher)->postJson("{$this->pdfBase()}/school-ranking")->assertOk();
        $this->assertSame($first->json('id'), $second->json('id'));

        // Updating a mark bumps snapshot version -> next request creates a NEW generation
        $student = Student::where('admission_number', 'A2')->firstOrFail();
        $mark = Mark::where('exam_id', $this->exam->id)->where('student_id', $student->id)->firstOrFail();
        $mark->update(['score' => 98]);

        $third = $this->actingAs($this->alphaTeacher)->postJson("{$this->pdfBase()}/school-ranking")->assertOk();
        $this->assertNotSame($first->json('id'), $third->json('id'));
        $this->assertGreaterThan((int) $first->json('snapshot_version'), (int) $third->json('snapshot_version'));
    }

    public function test_security_ownership_token_expiry_and_cleanup(): void
    {
        $genRes = $this->actingAs($this->alphaTeacher)->postJson("{$this->pdfBase()}/school-ranking")->assertOk();
        $genId = $genRes->json('id');
        $downloadUrl = $genRes->json('download_url');
        $statusUrl = $genRes->json('status_url');

        // Unauthenticated denied
        auth()->logout();
        $this->get($downloadUrl)->assertRedirect('/login');

        // Non-participating teacher denied
        $this->actingAs($this->outsiderTeacher)->postJson("{$this->pdfBase()}/school-ranking")->assertForbidden();

        // Another user (Beta teacher) cannot access Alpha teacher's generated report
        $this->actingAs($this->betaTeacher)->getJson($statusUrl)->assertForbidden();
        $this->actingAs($this->betaTeacher)->get($downloadUrl)->assertForbidden();

        // Invalid token denied even for owner
        $badUrl = preg_replace('/token=[^&]+/', 'token=wrongtoken', $downloadUrl);
        $this->actingAs($this->alphaTeacher)->get($badUrl)->assertForbidden();

        // Expired report rejected with 410 and deleted by cleanup command
        $gen = PdfReportGeneration::findOrFail($genId);
        $gen->update(['expires_at' => now()->subMinute()]);
        $this->actingAs($this->alphaTeacher)->get($downloadUrl)->assertStatus(410);

        Artisan::call('pdf:cleanup-expired');
        $this->assertNull(PdfReportGeneration::find($genId));
        $this->assertFalse(app(PdfReportStorageService::class)->exists($gen->file_path));

        // admins_only blocks normal teacher
        $this->exam->update(['results_visibility' => 'admins_only']);
        $this->actingAs($this->alphaTeacher)->postJson("{$this->pdfBase()}/school-ranking")->assertStatus(423);
    }
}
