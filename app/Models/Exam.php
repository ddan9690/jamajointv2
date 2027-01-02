<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Exam extends Model
{
    use SoftDeletes;

    protected $guarded = [];

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    /* Relationships */

    public function academicYear()
    {
        return $this->belongsTo(AcademicYear::class);
    }

    public function form()
    {
        return $this->belongsTo(Form::class);
    }

    public function subject()
    {
        return $this->belongsTo(Subject::class);
    }

    public function gradingSystem()
    {
        return $this->belongsTo(GradingSystem::class);
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }

    public function papers()
    {
        return $this->hasMany(ExamPaper::class);
    }

    public function examPapers()
    {
        return $this->hasMany(ExamPaper::class);
    }

    public function marks()
    {
        return $this->hasMany(Mark::class);
    }

    public function resultSnapshots()
    {
        return $this->hasMany(ExamResultSnapshot::class);
    }

    public function currentResultSnapshot()
    {
        return $this->hasOne(ExamResultSnapshot::class)
            ->where('is_current', true)
            ->where('status', ExamResultSnapshot::STATUS_READY)
            ->latestOfMany('version');
    }

    /** Schools registered to take part in this exam. */
    public function schools()
    {
        return $this->belongsToMany(School::class, 'exam_schools')
            ->withPivot('registered_by')
            ->withTimestamps();
    }

    /** Users assigned as exam admins via the dedicated ExamAdmin model. */
    public function admins()
    {
        return $this->belongsToMany(User::class, 'exam_admins', 'exam_id', 'user_id')
            ->using(ExamAdmin::class)
            ->withPivot('added_by')
            ->withTimestamps();
    }

    /* Authorization helpers */

    public function hasSchoolId(?int $schoolId): bool
    {
        return $schoolId !== null && $this->schools()->whereKey($schoolId)->exists();
    }

    /** Super admin, or an exam_admin whose school takes part or who is explicitly assigned. */
    public function isManagedBy(User $user): bool
    {
        if ($user->isSuperAdmin()) {
            return true;
        }

        if (! $user->isExamAdmin()) {
            return false;
        }

        return $this->hasSchoolId($user->school_id)
            || $this->admins()->whereKey($user->id)->exists();
    }

    /* Scopes */

    /** All exams for a super admin; participating-school or assigned exams for others. */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        if ($user->isSuperAdmin()) {
            return $query;
        }

        return $query->where(function (Builder $q) use ($user) {
            $hasCondition = false;

            if ($user->school_id) {
                $q->whereHas(
                    'schools',
                    fn (Builder $sq) => $sq->where('schools.id', $user->school_id)
                );
                $hasCondition = true;
            }

            if ($user->isExamAdmin()) {
                $method = $hasCondition ? 'orWhereHas' : 'whereHas';
                $q->{$method}(
                    'admins',
                    fn (Builder $aq) => $aq->where('users.id', $user->id)
                );
                $hasCondition = true;
            }

            if (! $hasCondition) {
                $q->whereRaw('1 = 0');
            }
        });
    }
}