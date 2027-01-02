<?php

namespace App\Http\Controllers;

use App\Models\Exam;
use App\Models\School;
use App\Models\User;
use Illuminate\Http\Request;
use Inertia\Inertia;

class DashboardController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();
        $isSuperAdmin = $user->isSuperAdmin();

        $examQuery = Exam::with([
            'academicYear:id,name',
            'form:id,name',
            'subject:id,name',
            'gradingSystem:id,name',
        ])->latest();

        if ($isSuperAdmin) {
            $exams = $examQuery->get();
            $stats = [
                ['label' => 'Exams', 'value' => $exams->count()],
                ['label' => 'Schools', 'value' => School::count()],
                ['label' => 'Teachers', 'value' => User::where('role', 'teacher')->count()],
                ['label' => 'Total users', 'value' => User::count()],
            ];
        } else {
            $exams = ($user->isTeacher() || $user->isExamAdmin())
                ? $examQuery->visibleTo($user)->get()
                : collect();

            $stats = [
                ['label' => 'Exams', 'value' => $exams->count()],
            ];
        }

        return Inertia::render('Dashboard', [
            'stats' => $stats,
            'exams' => $exams->map(fn (Exam $exam) => $this->card($exam, $user)),
            'isSuperAdmin' => $isSuperAdmin,
        ]);
    }

    /** Lightweight heartbeat to keep active users marked live. */
    public function heartbeat(Request $request)
    {
        if ($user = $request->user()) {
            $user->forceFill([
                'last_active_at' => now(),
                'last_login_ip' => $request->ip(),
            ])->saveQuietly();
        }

        return response()->noContent();
    }

    /** Users active in the last 2 minutes (super admin only). */
    public function onlineList(Request $request)
    {
        abort_unless($request->user()->isSuperAdmin(), 403);

        $users = User::with('school:id,name')
            ->where('last_active_at', '>=', now()->subMinutes(2))
            ->orderByDesc('last_active_at')
            ->orderBy('name')
            ->get(['id', 'name', 'role', 'school_id', 'phone', 'last_active_at']);

        return response()->json([
            'count' => $users->count(),
            'window_minutes' => 2,
            'users' => $users->map(fn (User $u) => [
                'id' => $u->id,
                'name' => $u->name,
                'role' => $u->role,
                'school' => $u->school?->name ?? 'Unassigned',
                'phone' => $u->phone,
                'last_active_human' => $u->last_active_at?->diffForHumans() ?? 'Just now',
                'is_self' => $u->id === $request->user()->id,
            ])->values(),
        ]);
    }

    private function card(Exam $exam, User $user): array
    {
        return [
            'id' => $exam->id,
            'slug' => $exam->slug,
            'name' => $exam->name,
            'year' => $exam->academicYear?->name,
            'form' => $exam->form?->name,
            'subject' => $exam->subject?->name,
            'grading_system' => $exam->gradingSystem?->name,
            'status' => $exam->status,
            'can_manage' => $user->can('manage', $exam),
        ];
    }
}