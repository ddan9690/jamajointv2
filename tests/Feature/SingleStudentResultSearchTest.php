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
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class SingleStudentResultSearchTest extends TestCase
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
    private User $alphaTeacher;
    private Exam $exam;
    private Exam $otherExam;
    private Student $alphaStudent;
    private Student $betaStudent;
    private Student $otherExamStudent;

    protected function setUp(): void
    {
        parent::setUp();

        $this->county = County::forceCreate(['name' => 'Kisii']);
        $this->year = AcademicYear::forceCreate(['name' => '2027', 'is_current' => true]);
        $this->form = Form::create(['name' => 'Form 4', 'slug' => 'form-4', 'level' => 4]);
        $this->subject = Subject::create(['name' => 'History', 'slug' => 'history', 'code' => '311', 'is_active' => true]);
        $this->gs = GradingSystem::create(['name' => 'KCSE', 'is_default' => true, 'is_custom' => false]);

        Grading::create(['grading_system_id' => $this->gs->id, 'grade' => 'A', 'min_score' => 80, 'max_score' => 100, 'points' => 12]);
        Grading::create(['grading_system_id' => $this->gs->id, 'grade' => 'B', 'min_score' => 60, 'max_score' => 79, 'points' => 9]);
        Grading::create(['grading_system_id' => $this->gs->id, 'grade' => 'C', 'min_score' => 40, 'max_score' => 59, 'points' => 6]);
        Grading::create(['grading_system_id' => $this->gs->id, 'grade' => 'E', 'min_score' => 0, 'max_score' => 39, 'points' => 1]);

        $this->alpha = School::create(['county_id' => $this->county->id, 'name' => 'Alpha High', 'slug' => 'alpha-high', 'type' => 'mixed']);
        $this->beta = School::create(['county_id' => $this->county->id, 'name' => 'Beta High', 'slug' => 'beta-high', 'type' => 'boys']);

        $this->superAdmin = User::create([
            'name' => 'Super Admin',
            'county_id' => $this->county->id,
            'school_id' => $this->alpha->id,
            'phone' => '254700000001',
            'email' => 'super-ssr@example.com',
            'password' => 'password',
            'role' => 'super_admin',
            'status' => 'active',
        ]);

        $this->alphaTeacher = User::create([
            'name' => 'Alpha Teacher',
            'county_id' => $this->county->id,
            'school_id' => $this->alpha->id,
            'phone' => '254700000002',
            'email' => 'teacher-ssr@example.com',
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
            'results_visibility' => 'public',
        ]);
        $this->exam->schools()->attach([$this->alpha->id, $this->beta->id]);

        $paper1 = SubjectPaper::create(['subject_id' => $this->subject->id, 'name' => 'Paper 1', 'slug' => 'paper-1', 'code' => 'P1', 'position' => 1]);
        $paper2 = SubjectPaper::create(['subject_id' => $this->subject->id, 'name' => 'Paper 2', 'slug' => 'paper-2', 'code' => 'P2', 'position' => 2]);

        $ep1 = ExamPaper::create(['exam_id' => $this->exam->id, 'subject_paper_id' => $paper1->id, 'out_of' => 100, 'percentage_contribution' => 50]);
        $ep2 = ExamPaper::create(['exam_id' => $this->exam->id, 'subject_paper_id' => $paper2->id, 'out_of' => 100, 'percentage_contribution' => 50]);

        $alphaStream = Stream::create(['school_id' => $this->alpha->id, 'form_id' => $this->form->id, 'name' => 'Green', 'slug' => 'green']);
        $betaStream = Stream::create(['school_id' => $this->beta->id, 'form_id' => $this->form->id, 'name' => 'Blue', 'slug' => 'blue']);

        $this->alphaStudent = Student::create([
            'school_id' => $this->alpha->id,
            'form_id' => $this->form->id,
            'stream_id' => $alphaStream->id,
            'admission_number' => '3456',
            'name' => 'Alice Alpha',
            'gender' => 'F',
        ]);

        $this->betaStudent = Student::create([
            'school_id' => $this->beta->id,
            'form_id' => $this->form->id,
            'stream_id' => $betaStream->id,
            'admission_number' => '34567',
            'name' => 'Brian Beta',
            'gender' => 'M',
        ]);

        // Alice: avg 70 (B), Beta Brian: avg 90 (A) -> Brian pos 1 overall (1 in Beta), Alice pos 2 overall (1 in Alpha)
        Mark::create(['exam_id' => $this->exam->id, 'student_id' => $this->alphaStudent->id, 'exam_paper_id' => $ep1->id, 'score' => 60, 'entered_by' => $this->superAdmin->id]);
        Mark::create(['exam_id' => $this->exam->id, 'student_id' => $this->alphaStudent->id, 'exam_paper_id' => $ep2->id, 'score' => 80, 'entered_by' => $this->superAdmin->id]);

        Mark::create(['exam_id' => $this->exam->id, 'student_id' => $this->betaStudent->id, 'exam_paper_id' => $ep1->id, 'score' => 90, 'entered_by' => $this->superAdmin->id]);
        Mark::create(['exam_id' => $this->exam->id, 'student_id' => $this->betaStudent->id, 'exam_paper_id' => $ep2->id, 'score' => 90, 'entered_by' => $this->superAdmin->id]);

        // Other exam student should NOT appear in Spark Joint Exam search
        $this->otherExam = Exam::create([
            'name' => 'Other Exam',
            'slug' => 'other-exam',
            'subject_id' => $this->subject->id,
            'form_id' => $this->form->id,
            'academic_year_id' => $this->year->id,
            'grading_system_id' => $this->gs->id,
            'created_by' => $this->superAdmin->id,
            'status' => 'published',
        ]);
        $this->otherExamStudent = Student::create([
            'school_id' => $this->alpha->id,
            'form_id' => $this->form->id,
            'stream_id' => $alphaStream->id,
            'admission_number' => '9999',
            'name' => 'Other Exam Student',
            'gender' => 'M',
        ]);
    }

    public function test_admin_can_search_students_across_all_schools_within_exam_only(): void
    {
        $res = $this->actingAs($this->superAdmin)
            ->getJson("/exams/{$this->exam->id}/{$this->exam->slug}/results/students/search?q=3456");

        $res->assertOk()
            ->assertJsonPath('is_admin', true)
            ->assertJsonCount(2, 'students')
            ->assertJsonPath('students.0.adm', '3456')
            ->assertJsonPath('students.0.school', 'Alpha High')
            ->assertJsonPath('students.1.adm', '34567')
            ->assertJsonPath('students.1.school', 'Beta High');

        $other = $this->actingAs($this->superAdmin)
            ->getJson("/exams/{$this->exam->id}/{$this->exam->slug}/results/students/search?q=9999");

        $other->assertOk()->assertJsonCount(0, 'students');
    }

    public function test_teacher_search_is_restricted_to_own_school_only(): void
    {
        $res = $this->actingAs($this->alphaTeacher)
            ->getJson("/exams/{$this->exam->id}/{$this->exam->slug}/results/students/search?q=3456");

        $res->assertOk()
            ->assertJsonPath('is_admin', false)
            ->assertJsonCount(1, 'students')
            ->assertJsonPath('students.0.adm', '3456')
            ->assertJsonPath('students.0.name', 'Alice Alpha');

        // Searching Beta student returns 0 for Alpha teacher
        $this->actingAs($this->alphaTeacher)
            ->getJson("/exams/{$this->exam->id}/{$this->exam->slug}/results/students/search?q=34567")
            ->assertOk()
            ->assertJsonCount(0, 'students');
    }

    public function test_single_student_result_page_shows_papers_grades_and_positions(): void
    {
        $this->actingAs($this->alphaTeacher)
            ->get("/exams/{$this->exam->id}/{$this->exam->slug}/results/students/{$this->alphaStudent->id}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Results/StudentResult')
                ->where('student.adm', '3456')
                ->where('student.name', 'Alice Alpha')
                ->where('student.avg', 70)
                ->where('student.grade', 'B')
                ->where('student.school_position', 1)
                ->where('student.school_total', 1)
                ->where('student.overall_position', 2)
                ->where('student.overall_total', 2)
                ->has('student.papers', 2)
                ->where('student.papers.0.score', 60)
                ->where('student.papers.0.grade', 'B')
                ->where('student.papers.1.score', 80)
                ->where('student.papers.1.grade', 'A')
            );

        // Teacher cannot view another school's student result directly
        $this->actingAs($this->alphaTeacher)
            ->get("/exams/{$this->exam->id}/{$this->exam->slug}/results/students/{$this->betaStudent->id}")
            ->assertForbidden();
    }
}
