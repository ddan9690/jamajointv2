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
use Tests\TestCase;

class UserDeletionTest extends TestCase
{
    use RefreshDatabase;

    public function test_deleting_user_who_created_exam_succeeds_without_fk_error_and_preserves_exam(): void
    {
        $county = County::forceCreate(['name' => 'Kisii']);
        $school = School::create(['county_id' => $county->id, 'name' => 'Alpha High', 'slug' => 'alpha-high', 'type' => 'mixed']);
        $year = AcademicYear::forceCreate(['name' => '2027', 'is_current' => true]);
        $form = Form::create(['name' => 'Form 4', 'slug' => 'form-4', 'level' => 4]);
        $subject = Subject::create(['name' => 'History', 'slug' => 'history', 'code' => '311', 'is_active' => true]);
        $gs = GradingSystem::create(['name' => 'KCSE', 'is_default' => true, 'is_custom' => false]);

        $superAdmin = User::create([
            'name' => 'Super Admin',
            'county_id' => $county->id,
            'school_id' => $school->id,
            'phone' => '254700000001',
            'email' => 'super-del@example.com',
            'password' => 'password',
            'role' => 'super_admin',
            'status' => 'active',
        ]);

        $creator = User::create([
            'name' => 'Exam Creator',
            'county_id' => $county->id,
            'school_id' => $school->id,
            'phone' => '254700000002',
            'email' => 'creator-del@example.com',
            'password' => 'password',
            'role' => 'exam_admin',
            'status' => 'active',
        ]);

        $exam = Exam::create([
            'name' => 'Spark Joint Exam',
            'slug' => 'spark-joint-exam',
            'subject_id' => $subject->id,
            'form_id' => $form->id,
            'academic_year_id' => $year->id,
            'grading_system_id' => $gs->id,
            'created_by' => $creator->id,
            'status' => 'published',
        ]);

        $exam->admins()->attach($creator->id);

        $this->actingAs($superAdmin)
            ->delete("/users/{$creator->id}")
            ->assertRedirect();

        $this->assertSoftDeleted('users', ['id' => $creator->id]);
        $this->assertDatabaseHas('exams', ['id' => $exam->id, 'created_by' => $creator->id]);
        $this->assertDatabaseMissing('exam_admins', ['exam_id' => $exam->id, 'user_id' => $creator->id]);

        $exam->refresh();
        $this->assertSame('Exam Creator', $exam->creator?->name);
    }
}
