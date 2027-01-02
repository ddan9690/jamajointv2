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
use App\Models\PdfReportGeneration;
use App\Models\School;
use App\Models\Stream;
use App\Models\Student;
use App\Models\Subject;
use App\Models\SubjectPaper;
use App\Models\User;
use App\Services\Pdf\PdfBrandingService;
use App\Services\Pdf\PdfReportDataService;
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
    }

    private function pdfBase(): string
    {
        return "/exams/{$this->exam->id}/{$this->exam->slug}/results/pdf";
    }

    public function test_logo_and_header_omit_grading_and_snapshot_metadata(): void
    {
        $branding = app(PdfBrandingService::class);
        $header = $branding->buildHeaderContext($this->exam, 'SCHOOL RANKING REPORT');

        $this->assertNotNull($header['logo_data_uri']);
        $this->assertStringStartsWith('data:image/png;base64,', $header['logo_data_uri']);
        $this->assertArrayNotHasKey('grading_system', $header);
        $this->assertArrayNotHasKey('snapshot_version', $header);
        $this->assertSame(now()->format('j F Y'), $header['generated_date']);

        $this->exam->exam_logo = 'exam-logos/does-not-exist.png';
        $this->assertNull($branding->resolveLogoDataUri($this->exam));

        $this->exam->exam_logo = '../../etc/passwd';
        $this->assertNull($branding->resolveLogoDataUri($this->exam));

        $this->exam->exam_logo = null;
        $this->assertNull($branding->resolveLogoDataUri($this->exam));
    }

    public function test_results_index_dropdown_contains_only_individual_pdf_options(): void
    {
        $res = $this->actingAs($this->alphaTeacher)
            ->get("/exams/{$this->exam->id}/{$this->exam->slug}/results")
            ->assertOk();

        $html = $res->getContent();
        $this->assertStringNotContainsString('Download All Reports (PDF)', $html);
        $this->assertStringNotContainsString('ZIP', strtoupper($html));

        $posSchools = strpos($html, 'School Ranking (PDF)');
        $posMySchool = strpos($html, 'My School Results (PDF)');
        $posOverall = strpos($html, 'Overall Student Ranking (PDF)');
        $posTop = strpos($html, 'Top Students (PDF)');

        $this->assertNotFalse($posSchools);
        $this->assertNotFalse($posMySchool);
        $this->assertNotFalse($posOverall);
        $this->assertNotFalse($posTop);

        $this->assertTrue($posSchools < $posMySchool);
        $this->assertTrue($posMySchool < $posOverall);
        $this->assertTrue($posOverall < $posTop);
    }

    public function test_all_four_individual_pdfs_render_with_expected_orientations_without_snapshots(): void
    {
        // Ensure zero snapshots exist: PDF generation must work strictly from live data
        ExamResultSnapshot::where('exam_id', $this->exam->id)->delete();

        // 1. School Ranking PDF -> Portrait
        $sr = $this->actingAs($this->alphaTeacher)->postJson("{$this->pdfBase()}/school-ranking")->assertOk();
        $sr->assertJsonPath('status', 'completed')->assertJsonPath('progress', 100);
        $srFile = app(PdfReportStorageService::class)->absolutePath(PdfReportGeneration::findOrFail($sr->json('id'))->file_path);
        $this->assertStringStartsWith('%PDF-', (string) file_get_contents($srFile));
        $fpdiSr = new Fpdi();
        $fpdiSr->setSourceFile($srFile);
        $this->assertSame('P', $fpdiSr->getTemplateSize($fpdiSr->importPage(1))['orientation']);

        // 2. My School Results PDF -> Portrait summary + Landscape merit list
        $ms = $this->actingAs($this->alphaTeacher)->postJson("{$this->pdfBase()}/my-school?school_id={$this->beta->id}")->assertOk();
        $ms->assertJsonPath('status', 'completed');
        $msGen = PdfReportGeneration::findOrFail($ms->json('id'));
        $this->assertSame($this->alpha->id, $msGen->school_id);
        $msFile = app(PdfReportStorageService::class)->absolutePath($msGen->file_path);
        $fpdiMs = new Fpdi();
        $msPages = $fpdiMs->setSourceFile($msFile);
        $this->assertGreaterThanOrEqual(2, $msPages);
        $this->assertSame('P', $fpdiMs->getTemplateSize($fpdiMs->importPage(1))['orientation']);
        $this->assertSame('L', $fpdiMs->getTemplateSize($fpdiMs->importPage($msPages))['orientation']);

        // 3. Overall Student Ranking PDF -> Landscape mandatory
        $os = $this->actingAs($this->alphaTeacher)->postJson("{$this->pdfBase()}/overall-students")->assertOk();
        $os->assertJsonPath('status', 'completed');
        $osFile = app(PdfReportStorageService::class)->absolutePath(PdfReportGeneration::findOrFail($os->json('id'))->file_path);
        $fpdiOs = new Fpdi();
        $fpdiOs->setSourceFile($osFile);
        $this->assertSame('L', $fpdiOs->getTemplateSize($fpdiOs->importPage(1))['orientation']);

        // 4. Top Students PDF -> Landscape
        $ts = $this->actingAs($this->alphaTeacher)->postJson("{$this->pdfBase()}/top-students")->assertOk();
        $ts->assertJsonPath('status', 'completed');
        $tsFile = app(PdfReportStorageService::class)->absolutePath(PdfReportGeneration::findOrFail($ts->json('id'))->file_path);
        $fpdiTs = new Fpdi();
        $this->assertGreaterThanOrEqual(3, $fpdiTs->setSourceFile($tsFile));
        $this->assertSame('L', $fpdiTs->getTemplateSize($fpdiTs->importPage(1))['orientation']);

        // Confirm zero snapshots were created during PDF generation
        $this->assertSame(0, ExamResultSnapshot::where('exam_id', $this->exam->id)->count());
    }

    public function test_pdf_reflects_live_mark_changes_immediately_without_stale_cache(): void
    {
        $liveBefore = app(PdfReportDataService::class)->computeLiveExamData($this->exam);
        // Beta: 1 student with 91% (A = 12 points) -> 12.0000
        // Alpha: Alice 85% (A = 12 pts), Brian 52% (C = 6 pts) -> (12+6)/2 = 9.0000
        // Overall: (12+12+6)/3 = 10.0000
        $this->assertSame('12.0000', $liveBefore['schools'][0]['mean_score']);
        $this->assertSame('9.0000', $liveBefore['schools'][1]['mean_score']);
        $this->assertSame('10.0000', $liveBefore['overall']['mean_score']);

        // Update Brian Otieno's (A2) Paper 1 mark from 50 -> 100 (avg 77% -> B = 9 pts)
        $student = Student::where('admission_number', 'A2')->firstOrFail();
        $mark = Mark::where('exam_id', $this->exam->id)
            ->where('exam_paper_id', $this->paper1->id)
            ->where('student_id', $student->id)
            ->firstOrFail();
        $mark->update(['score' => 100]);

        $liveAfter = app(PdfReportDataService::class)->computeLiveExamData($this->exam);
        $alphaAfter = collect($liveAfter['schools'])->firstWhere('school_id', $this->alpha->id);
        // Alpha: Alice=12 pts, Brian=9 pts => mean = (12+9)/2 = 10.5000
        $this->assertSame('10.5000', $alphaAfter['mean_score']);
        $this->assertSame('11.0000', $liveAfter['overall']['mean_score']);

        // Requesting a new PDF creates a fresh generation reflecting live marks
        $res = $this->actingAs($this->alphaTeacher)->postJson("{$this->pdfBase()}/school-ranking")->assertOk();
        $res->assertJsonPath('status', 'completed');
    }

    public function test_security_ownership_token_expiry_and_cleanup(): void
    {
        $genRes = $this->actingAs($this->alphaTeacher)->postJson("{$this->pdfBase()}/school-ranking")->assertOk();
        $genId = $genRes->json('id');
        $downloadUrl = $genRes->json('download_url');
        $statusUrl = $genRes->json('status_url');

        auth()->logout();
        $this->get($downloadUrl)->assertRedirect('/login');

        $this->actingAs($this->outsiderTeacher)->postJson("{$this->pdfBase()}/school-ranking")->assertForbidden();

        $this->actingAs($this->betaTeacher)->getJson($statusUrl)->assertForbidden();
        $this->actingAs($this->betaTeacher)->get($downloadUrl)->assertForbidden();

        $badUrl = preg_replace('/token=[^&]+/', 'token=wrongtoken', $downloadUrl);
        $this->actingAs($this->alphaTeacher)->get($badUrl)->assertForbidden();

        $gen = PdfReportGeneration::findOrFail($genId);
        $gen->update(['expires_at' => now()->subMinute()]);
        $this->actingAs($this->alphaTeacher)->get($downloadUrl)->assertStatus(410);

        Artisan::call('pdf:cleanup-expired');
        $this->assertNull(PdfReportGeneration::find($genId));
        $this->assertFalse(app(PdfReportStorageService::class)->exists($gen->file_path));

        $this->exam->update(['results_visibility' => 'admins_only']);
        $this->actingAs($this->alphaTeacher)->postJson("{$this->pdfBase()}/school-ranking")->assertStatus(423);
    }
}
