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

class RoleAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    private County $county;
    private AcademicYear $year;
    private Form $form;
    private Subject $subject;
    private GradingSystem $gs;
    private School $alpha;
    private School $beta;
    private School $gamma;
    private User $superAdmin;
    private User $alphaExamAdmin;
    private User $gammaUser;
    private User $alphaTeacher;
    private Exam $alphaExam;
    private Exam $betaExam;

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
        $this->gamma = School::create(['county_id' => $this->county->id, 'name' => 'Gamma Girls', 'slug' => 'gamma-girls', 'type' => 'girls']);

        $this->superAdmin = User::create([
            'name' => 'Super Admin',
            'county_id' => $this->county->id,
            'school_id' => $this->alpha->id,
            'phone' => '254700000001',
            'email' => 'super-auth@example.com',
            'password' => 'password',
            'role' => 'super_admin',
            'status' => 'active',
        ]);

        $this->alphaExamAdmin = User::create([
            'name' => 'Alpha Exam Admin',
            'county_id' => $this->county->id,
            'school_id' => $this->alpha->id,
            'phone' => '254700000002',
            'email' => 'alpha-ea@example.com',
            'password' => 'password',
            'role' => 'exam_admin',
            'status' => 'active',
        ]);

        $this->gammaUser = User::create([
            'name' => 'Gamma Teacher',
            'county_id' => $this->county->id,
            'school_id' => $this->gamma->id,
            'phone' => '254700000003',
            'email' => 'gamma-teacher@example.com',
            'password' => 'password',
            'role' => 'teacher',
            'status' => 'active',
        ]);

        $this->alphaTeacher = User::create([
            'name' => 'Alpha Teacher',
            'county_id' => $this->county->id,
            'school_id' => $this->alpha->id,
            'phone' => '254700000004',
            'email' => 'alpha-teacher@example.com',
            'password' => 'password',
            'role' => 'teacher',
            'status' => 'active',
        ]);

        $this->alphaExam = Exam::create([
            'name' => 'Alpha Joint Exam',
            'academic_year_id' => $this->year->id,
            'form_id' => $this->form->id,
            'subject_id' => $this->subject->id,
            'grading_system_id' => $this->gs->id,
            'status' => 'draft',
            'results_visibility' => 'admins_only',
            'mark_submission_mode' => 'admins_only',
            'created_by' => $this->superAdmin->id,
            'slug' => 'alpha-joint-exam',
        ]);
        $this->alphaExam->schools()->attach([$this->alpha->id]);

        $this->betaExam = Exam::create([
            'name' => 'Beta Joint Exam',
            'academic_year_id' => $this->year->id,
            'form_id' => $this->form->id,
            'subject_id' => $this->subject->id,
            'grading_system_id' => $this->gs->id,
            'status' => 'published',
            'results_visibility' => 'public',
            'mark_submission_mode' => 'admins_only',
            'created_by' => $this->superAdmin->id,
            'slug' => 'beta-joint-exam',
        ]);
        $this->betaExam->schools()->attach([$this->beta->id]);
    }

    public function test_registration_defaults_role_to_teacher(): void
    {
        $this->post('/register', [
            'name' => 'New Teacher',
            'county_id' => $this->county->id,
            'school_id' => $this->alpha->id,
            'phone' => '0712345678',
            'email' => 'new-teacher@example.com',
            'password' => 'Password123',
            'password_confirmation' => 'Password123',
        ])->assertRedirect('/');

        $user = User::where('email', 'new-teacher@example.com')->firstOrFail();
        $this->assertSame('teacher', $user->role);
    }

    public function test_teacher_cannot_access_exam_management_index_show_or_admin_routes(): void
    {
        $this->actingAs($this->alphaTeacher)->get('/exams')->assertForbidden();
        $this->actingAs($this->alphaTeacher)->get("/exams/{$this->alphaExam->id}/{$this->alphaExam->slug}")->assertForbidden();
        $this->actingAs($this->alphaTeacher)->get("/exams/{$this->alphaExam->id}/{$this->alphaExam->slug}/admins")->assertForbidden();
        $this->actingAs($this->alphaTeacher)->patch("/exams/{$this->alphaExam->id}/{$this->alphaExam->slug}/settings", ['status' => 'published'])->assertForbidden();
        $this->actingAs($this->alphaTeacher)->delete("/exams/{$this->alphaExam->id}/{$this->alphaExam->slug}")->assertForbidden();

        // Dashboard shows participating exam with can_manage = false and isSuperAdmin = false
        $this->actingAs($this->alphaTeacher)->get('/')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('isSuperAdmin', false)
                ->has('exams', 1)
                ->where('exams.0.id', $this->alphaExam->id)
                ->where('exams.0.can_manage', false)
            );
    }

    public function test_super_admin_can_assign_any_user_even_from_non_participating_school_and_exam_admin_cannot(): void
    {
        // Gamma user's school does NOT participate in betaExam, yet Super Admin can search and assign them
        $search = $this->actingAs($this->superAdmin)
            ->getJson("/exams/{$this->betaExam->id}/{$this->betaExam->slug}/admins/search?q=Gamma");
        $search->assertOk()->assertJsonFragment(['id' => $this->gammaUser->id]);

        $this->actingAs($this->superAdmin)
            ->post("/exams/{$this->betaExam->id}/{$this->betaExam->slug}/admins", ['user_id' => $this->gammaUser->id])
            ->assertRedirect();

        $this->gammaUser->refresh();
        $this->assertSame('exam_admin', $this->gammaUser->role);
        $this->assertTrue($this->betaExam->admins()->whereKey($this->gammaUser->id)->exists());

        // Assigned exam_admin (from non-participating Gamma school) can now access & manage betaExam
        $this->actingAs($this->gammaUser)->get('/exams')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('canCreate', false)
                ->where('canEdit', false)
                ->where('canDelete', false)
                ->has('exams', 1)
                ->where('exams.0.id', $this->betaExam->id)
            );

        $this->actingAs($this->gammaUser)->get("/exams/{$this->betaExam->id}/{$this->betaExam->slug}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('canManage', true)
                ->where('canManageAdmins', false)
            );

        // Assigned exam_admin can also see betaExam on Dashboard with can_manage = true and isSuperAdmin = false
        $this->actingAs($this->gammaUser)->get('/')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('isSuperAdmin', false)
                ->has('exams', 1)
                ->where('exams.0.id', $this->betaExam->id)
                ->where('exams.0.can_manage', true)
            );

        // Assigned exam_admin can view published results of betaExam even though their school isn't in betaExam
        $this->actingAs($this->gammaUser)->get("/exams/{$this->betaExam->id}/{$this->betaExam->slug}/results")->assertOk();

        // Exam admin CANNOT add or remove other exam admins!
        $this->actingAs($this->gammaUser)->get("/exams/{$this->betaExam->id}/{$this->betaExam->slug}/admins")->assertForbidden();
        $this->actingAs($this->gammaUser)->getJson("/exams/{$this->betaExam->id}/{$this->betaExam->slug}/admins/search?q=Alpha")->assertForbidden();
        $this->actingAs($this->gammaUser)->post("/exams/{$this->betaExam->id}/{$this->betaExam->slug}/admins", ['user_id' => $this->alphaTeacher->id])->assertForbidden();
        $this->actingAs($this->gammaUser)->delete("/exams/{$this->betaExam->id}/{$this->betaExam->slug}/admins/{$this->gammaUser->id}")->assertForbidden();

        // Removing the last assigned exam reverts Gamma user back to teacher
        $this->actingAs($this->superAdmin)
            ->delete("/exams/{$this->betaExam->id}/{$this->betaExam->slug}/admins/{$this->gammaUser->id}")
            ->assertRedirect();
        $this->assertSame('teacher', $this->gammaUser->fresh()->role);
    }

    public function test_exam_admin_can_manage_participating_school_exam_but_not_unrelated_exams_or_exam_crud(): void
    {
        // Alpha exam admin can access /exams (sees only alphaExam, not betaExam)
        $this->actingAs($this->alphaExamAdmin)->get('/exams')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('canCreate', false)
                ->where('canEdit', false)
                ->where('canDelete', false)
                ->has('exams', 1)
                ->where('exams.0.id', $this->alphaExam->id)
            );

        // Alpha exam admin can manage alphaExam (participating school)
        $this->actingAs($this->alphaExamAdmin)->get("/exams/{$this->alphaExam->id}/{$this->alphaExam->slug}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('canManage', true)
                ->where('canManageAdmins', false)
            );
        $this->actingAs($this->alphaExamAdmin)
            ->patch("/exams/{$this->alphaExam->id}/{$this->alphaExam->slug}/settings", ['status' => 'published'])
            ->assertRedirect();
        $this->assertSame('published', $this->alphaExam->fresh()->status);

        // Alpha exam admin CANNOT access betaExam (neither assigned nor participating school)
        $this->actingAs($this->alphaExamAdmin)->get("/exams/{$this->betaExam->id}/{$this->betaExam->slug}")->assertForbidden();
        $this->actingAs($this->alphaExamAdmin)->patch("/exams/{$this->betaExam->id}/{$this->betaExam->slug}/settings", ['status' => 'draft'])->assertForbidden();

        // Alpha exam admin CANNOT create, update metadata, or delete exams (Super Admin only)
        $this->actingAs($this->alphaExamAdmin)->post('/exams', [])->assertForbidden();
        $this->actingAs($this->alphaExamAdmin)->put("/exams/{$this->alphaExam->id}/{$this->alphaExam->slug}", [])->assertForbidden();
        $this->actingAs($this->alphaExamAdmin)->delete("/exams/{$this->alphaExam->id}/{$this->alphaExam->slug}")->assertForbidden();

        // Super Admin has full access to all exams and manage-admins
        $this->actingAs($this->superAdmin)->get('/exams')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('canCreate', true)
                ->where('canEdit', true)
                ->where('canDelete', true)
                ->has('exams', 2)
            );
        $this->actingAs($this->superAdmin)->get("/exams/{$this->betaExam->id}/{$this->betaExam->slug}/admins")->assertOk();
    }
}
