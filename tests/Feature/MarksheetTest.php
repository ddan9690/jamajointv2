<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\County;
use App\Models\Exam;
use App\Models\Form;
use App\Models\GradingSystem;
use App\Models\School;
use App\Models\Stream;
use App\Models\Student;
use App\Models\Subject;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class MarksheetTest extends TestCase
{
    use RefreshDatabase;

    private County $county;
    private AcademicYear $year;
    private Form $form;
    private Subject $subject;
    private GradingSystem $gs;
    private School $alpha;
    private School $beta;
    private User $superAdmin;
    private User $alphaExamAdmin;
    private User $otherExamAdmin;
    private User $teacher;
    private Exam $exam;

    protected function setUp(): void
    {
        parent::setUp();

        $this->county = County::forceCreate(['name' => 'Kisii']);
        $this->year = AcademicYear::forceCreate(['name' => '2027', 'is_current' => true]);
        $this->form = Form::create(['name' => 'Form 4', 'slug' => 'form-4', 'level' => 4]);
        $this->subject = Subject::create(['name' => 'History', 'slug' => 'history', 'code' => '311', 'is_active' => true]);
        $this->gs = GradingSystem::create(['name' => 'KCSE', 'is_default' => true, 'is_custom' => false]);

        $this->alpha = School::create(['county_id' => $this->county->id, 'name' => 'Alpha High', 'slug' => 'alpha-high', 'type' => 'mixed']);
        $this->beta = School::create(['county_id' => $this->county->id, 'name' => 'Beta High', 'slug' => 'beta-high', 'type' => 'boys']);

        $this->superAdmin = User::create([
            'name' => 'Super Admin',
            'county_id' => $this->county->id,
            'school_id' => $this->alpha->id,
            'phone' => '254700000001',
            'email' => 'super-ms@example.com',
            'password' => 'password',
            'role' => 'super_admin',
            'status' => 'active',
        ]);

        $this->alphaExamAdmin = User::create([
            'name' => 'Alpha Exam Admin',
            'county_id' => $this->county->id,
            'school_id' => $this->alpha->id,
            'phone' => '254700000002',
            'email' => 'alpha-ms@example.com',
            'password' => 'password',
            'role' => 'exam_admin',
            'status' => 'active',
        ]);

        $this->otherExamAdmin = User::create([
            'name' => 'Other Exam Admin',
            'county_id' => $this->county->id,
            'school_id' => $this->beta->id,
            'phone' => '254700000003',
            'email' => 'other-ms@example.com',
            'password' => 'password',
            'role' => 'exam_admin',
            'status' => 'active',
        ]);

        $this->teacher = User::create([
            'name' => 'Teacher User',
            'county_id' => $this->county->id,
            'school_id' => $this->alpha->id,
            'phone' => '254700000004',
            'email' => 'teacher-ms@example.com',
            'password' => 'password',
            'role' => 'teacher',
            'status' => 'active',
        ]);

        $this->exam = Exam::create([
            'name' => 'Spark Joint Exam',
            'slug' => 'spark-joint-exam',
            'subject_id' => $this->subject->id,
            'form_id' => $this->form->id,
            'academic_year_id' => $this->year->id,
            'grading_system_id' => $this->gs->id,
            'created_by' => $this->superAdmin->id,
            'status' => 'published',
        ]);

        $this->exam->schools()->attach([$this->alpha->id]);
        $this->exam->admins()->attach([$this->alphaExamAdmin->id]);

        $red = Stream::create(['school_id' => $this->alpha->id, 'form_id' => $this->form->id, 'name' => 'Red', 'slug' => 'red']);
        $green = Stream::create(['school_id' => $this->alpha->id, 'form_id' => $this->form->id, 'name' => 'Green', 'slug' => 'green']);

        Student::create([
            'school_id' => $this->alpha->id,
            'form_id' => $this->form->id,
            'stream_id' => $red->id,
            'admission_number' => '102',
            'name' => 'John Red',
            'gender' => 'M',
        ]);

        Student::create([
            'school_id' => $this->alpha->id,
            'form_id' => $this->form->id,
            'stream_id' => $green->id,
            'admission_number' => '101',
            'name' => 'Jane Green',
            'gender' => 'F',
        ]);
    }

    public function test_teacher_and_unrelated_exam_admin_cannot_access_marksheets(): void
    {
        $marksheetsUrl = "/exams/{$this->exam->id}/{$this->exam->slug}/marks/marksheets";
        $pdfUrl = "/exams/{$this->exam->id}/{$this->exam->slug}/marks/marksheets/schools/{$this->alpha->id}/{$this->alpha->slug}/pdf";

        $this->actingAs($this->teacher)->get($marksheetsUrl)->assertForbidden();
        $this->actingAs($this->teacher)->get($pdfUrl)->assertForbidden();

        $this->actingAs($this->otherExamAdmin)->get($marksheetsUrl)->assertForbidden();
        $this->actingAs($this->otherExamAdmin)->get($pdfUrl)->assertForbidden();
    }

    public function test_marksheets_page_lists_participating_schools_with_student_counts(): void
    {
        $url = "/exams/{$this->exam->id}/{$this->exam->slug}/marks/marksheets";

        $this->actingAs($this->alphaExamAdmin)
            ->get($url)
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Marks/Marksheets')
                ->where('exam.id', $this->exam->id)
                ->has('schools', 1)
                ->where('schools.0.name', 'Alpha High')
                ->where('schools.0.county', 'Kisii')
                ->where('schools.0.students_count', 2)
            );
    }

    public function test_non_participating_school_returns_404_for_marksheet_pdf(): void
    {
        $pdfUrl = "/exams/{$this->exam->id}/{$this->exam->slug}/marks/marksheets/schools/{$this->beta->id}/{$this->beta->slug}/pdf";

        $this->actingAs($this->superAdmin)
            ->get($pdfUrl)
            ->assertNotFound();
    }

    public function test_authorized_admins_can_download_marksheet_pdf_with_ascending_streams(): void
    {
        $pdfUrl = "/exams/{$this->exam->id}/{$this->exam->slug}/marks/marksheets/schools/{$this->alpha->id}/{$this->alpha->slug}/pdf";

        $response = $this->actingAs($this->alphaExamAdmin)->get($pdfUrl);
        $response->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $response->headers->get('content-type'));

        $file = $response->getFile();
        $bytes = file_get_contents($file->getPathname());
        $this->assertStringStartsWith('%PDF-', $bytes);

        // Super admin can also download
        $this->actingAs($this->superAdmin)->get($pdfUrl)->assertOk();
    }

    public function test_marksheet_blade_renders_streams_in_ascending_order_with_page_breaks_and_empty_papers(): void
    {
        $html = view('pdf.marksheet', [
            'header' => [
                'exam_name' => 'SPARK JOINT EXAM',
                'subtitle' => '2027 | FORM 4',
                'year' => '2027',
                'form' => 'Form 4',
                'subject' => 'History',
                'school_name' => 'Alpha High',
                'report_title' => 'MARKSHEET',
                'logo_data_uri' => null,
            ],
            'schoolName' => 'Alpha High',
            'streams' => [
                [
                    'name' => 'Green',
                    'students' => [
                        ['adm' => '101', 'name' => 'Jane Green'],
                    ],
                ],
                [
                    'name' => 'Red',
                    'students' => [
                        ['adm' => '102', 'name' => 'John Red'],
                    ],
                ],
            ],
        ])->render();

        $greenPos = strpos($html, 'STREAM: GREEN');
        $redPos = strpos($html, 'STREAM: RED');

        $this->assertNotFalse($greenPos);
        $this->assertNotFalse($redPos);
        $this->assertLessThan($redPos, $greenPos);
        $this->assertStringContainsString('stream-page-break', $html);
        $this->assertStringContainsString('SPARK JOINT EXAM FORM 4 - 2027', $html);
        $this->assertStringContainsString('HISTORY', $html);
        $this->assertStringContainsString('ALPHA HIGH', $html);
        $this->assertStringContainsString('MARKSHEET', $html);
        $this->assertStringContainsString('<div class="running-school-header">Alpha High</div>', $html);
        $this->assertStringContainsString('<th colspan="6">STREAM: GREEN</th>', $html);
        $this->assertStringContainsString('<th colspan="6">STREAM: RED</th>', $html);
        $this->assertStringNotContainsString('Paper 1', $html);
        $this->assertStringNotContainsString('Paper 2', $html);
        $this->assertStringNotContainsString('Paper 3', $html);
        $this->assertStringContainsString('<th class="col-blank-head">&nbsp;</th>', $html);
        $this->assertStringContainsString('<td class="col-paper"></td>', $html);
    }
}
