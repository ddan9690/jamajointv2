<?php

namespace App\Policies;

use App\Models\Exam;
use App\Models\User;

class ExamPolicy
{
    // The super admin is approved by Gate::before.

    /** Access the exam management list: exam admins only (teachers are denied). */
    public function viewAny(User $user): bool
    {
        return $user->isExamAdmin();
    }

    /** View/manage exam details page: exam admins for exams they are assigned to or their school participates in. */
    public function view(User $user, Exam $exam): bool
    {
        return $user->isExamAdmin() && $exam->isManagedBy($user);
    }

    /** Settings, papers and school registration. */
    public function manage(User $user, Exam $exam): bool
    {
        return $user->isExamAdmin() && $exam->isManagedBy($user);
    }

    /** Add and remove exam admins (super admin only). */
    public function manageAdmins(User $user, Exam $exam): bool
    {
        return false;
    }

    public function create(User $user): bool
    {
        return false;
    }

    public function update(User $user, Exam $exam): bool
    {
        return false;
    }

    public function delete(User $user, Exam $exam): bool
    {
        return false;
    }
}
