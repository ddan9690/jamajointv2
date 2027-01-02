<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\County;
use App\Models\Exam;
use App\Models\Form;
use App\Models\GradingSystem;
use App\Models\School;
use App\Models\Subject;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ExamIndexSearchTest extends TestCase
{
    use RefreshDatabase;

    private User $superAdmin;
    private User $teacher;
    private Exam $spark;
    private Exam $kisumiro;

    protected function setUp(): void
    {
        parent::setUp();

        $county = County::forceCreate(['name' => 'Kiambu']);
        $year2027 = AcademicYear::forceCreate(['name' => '2027', 'is_current' => true]);
        $year2026 = AcademicYear::forceCreate(['name' => '2026', 'is_current' => false]);
        $form4 = Form::create(['name' => 'Form 4', 'slug' => 'form-4', 'level' => 4]);
        $form3 = Form::create(['name' => 'Form 3', 'slug' => 'form-3', 'level' => 3]);

        $english = Subject::create(['name' => 'English', 'slug' => 'english', 'code' => '101', 'is_active' => true]);
        $cre = Subject::create(['name' => 'Christian Religious Education', 'slug' => 'cre', 'code' => '313', 'is_active' => true]);
        $gs = GradingSystem::create(['name' => 'KCSE', 'is_default' => true, 'is_custom' => false]);

        $schoolA = School::create(['county_id' => $county->id, 'name' => 'School A', 'slug' => 'school-a', 'type' => 'mixed']);

        $this->superAdmin = User::create([
            'name' => 'Super Admin',
            'county_id' => $county->id,
            'school_id' => $schoolA->id,
            'phone' => '0766000001',
            'email' => 'super-idx@example.com',
            'password' => 'password',
            'role' => 'super_admin',
            'status' => 'active',
        ]);

        $this->teacher = User::create([
            'name' => 'Exam Admin A',
            'county_id' => $county->id,
            'school_id' => $schoolA->id,
            'phone' => '0766000002',
            'email' => 'teacher-idx@example.com',
            'password' => 'password',
            'role' => 'exam_admin',
            'status' => 'active',
        ]);

        $this->spark = Exam::create([
            'name' => 'Spark Joint Examinations',
            'academic_year_id' => $year2027->id,
            'form_id' => $form4->id,
            'subject_id' => $english->id,
            'grading_system_id' => $gs->id,
            'status' => 'published',
            'results_visibility' => 'public',
            'mark_submission_mode' => 'admins_only',
            'created_by' => $this->superAdmin->id,
            'slug' => 'spark-joint-examinations',
        ]);

        $this->kisumiro = Exam::create([
            'name' => 'Kisumiro Joint Examination',
            'academic_year_id' => $year2026->id,
            'form_id' => $form3->id,
            'subject_id' => $cre->id,
            'grading_system_id' => $gs->id,
            'status' => 'draft',
            'results_visibility' => 'admins_only',
            'mark_submission_mode' => 'admins_only',
            'created_by' => $this->superAdmin->id,
            'slug' => 'kisumiro-joint-examination',
        ]);

        // Only register schoolA for Spark (teacher should never see Kisumiro)
        $this->spark->schools()->attach([$schoolA->id]);
    }

    public function test_search_matches_title_subject_year_form_and_status_case_insensitively(): void
    {
        // Title
        $this->actingAs($this->superAdmin)->get('/exams?search=spark')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Exams/Index')
                ->has('exams', 1)
                ->where('exams.0.id', $this->spark->id)
                ->where('filters.search', 'spark')
            );

        // Subject (partial, case-insensitive)
        $this->actingAs($this->superAdmin)->get('/exams?search=religious')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('exams', 1)
                ->where('exams.0.id', $this->kisumiro->id)
            );

        // Academic year
        $this->actingAs($this->superAdmin)->get('/exams?search=2027')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('exams', 1)
                ->where('exams.0.id', $this->spark->id)
            );

        // Form
        $this->actingAs($this->superAdmin)->get('/exams?search=form+3')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('exams', 1)
                ->where('exams.0.id', $this->kisumiro->id)
            );

        // Status
        $this->actingAs($this->superAdmin)->get('/exams?search=DRAFT')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('exams', 1)
                ->where('exams.0.id', $this->kisumiro->id)
            );

        // No match
        $this->actingAs($this->superAdmin)->get('/exams?search=nonexistent')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('exams', 0)
                ->where('filters.search', 'nonexistent')
            );

        // Wildcard characters are escaped cleanly
        $this->actingAs($this->superAdmin)->get('/exams?search=%25')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->has('exams', 0));
    }

    public function test_search_respects_school_visibility_scope(): void
    {
        $this->actingAs($this->teacher)->get('/exams?search=joint')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('exams', 1)
                ->where('exams.0.id', $this->spark->id)
            );

        $this->actingAs($this->teacher)->get('/exams?search=kisumiro')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->has('exams', 0));
    }
}
