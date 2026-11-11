<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\QuizAttempt;
use App\Models\StudySession;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class UserController extends Controller
{
    /** Read-only user list for the admin dashboard. No subscription column yet — that only
     * means something once Subscription (free/premium) actually exists, which isn't built. */
    public function index(): JsonResponse
    {
        // select() must come before withCount() — paginate()'s own column list is silently
        // ignored once withCount() has already populated the query's select clause.
        $users = User::select(['id', 'name', 'email', 'role', 'xp', 'created_at'])
            ->withCount('subjects')
            ->orderByDesc('created_at')
            ->paginate(50);

        return response()->json($users);
    }

    /** The per-student detail view Stefan's QA asked for — profile fields plus the same kind
     * of activity stats the Overview screen already shows in aggregate, scoped to one user. */
    public function show(User $user): JsonResponse
    {
        return response()->json($this->detailPayload($user));
    }

    /** Support/admin editing of a student's own profile fields — not a replacement for the
     * student's own account screen, just lets support fix a typo or correct a dropped field
     * without needing the student to do it themselves. Deliberately excludes `role` — that
     * stays guarded (see the model's #[Fillable] comment) and is never settable through a
     * routine profile-edit form, only through a context that's already verified the caller may
     * grant it. */
    public function update(Request $request, User $user): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'grade_year' => ['nullable', 'string', 'max:50'],
            'curriculum' => ['nullable', 'string', 'max:255'],
            'city' => ['nullable', 'string', 'max:255'],
        ]);

        $user->update($validated);

        // Same shape as show() — the detail page re-renders its stats cards straight off this
        // response, and a bare $user->load(...) here once left `stats` undefined and crashed it.
        return response()->json($this->detailPayload($user));
    }

    private function detailPayload(User $user): array
    {
        $user->load('subjects:id,name,color_key');

        $completedSessions = StudySession::where('user_id', $user->id)->where('status', 'completed')->count();
        $totalStudyMinutes = (int) StudySession::where('user_id', $user->id)->where('status', 'completed')->sum('actual_minutes');
        $totalQuizAttempts = QuizAttempt::where('user_id', $user->id)->count();
        $completedQuizAttempts = QuizAttempt::where('user_id', $user->id)->where('status', 'completed')->count();

        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'role' => $user->role,
            'grade_year' => $user->grade_year,
            'curriculum' => $user->curriculum,
            'city' => $user->city,
            'goal_type' => $user->goal_type,
            'weekly_study_goal_hours' => $user->weekly_study_goal_hours,
            'xp' => $user->xp,
            'created_at' => $user->created_at,
            'subjects' => $user->subjects,
            'stats' => [
                'completed_sessions' => $completedSessions,
                'total_study_minutes' => $totalStudyMinutes,
                'total_quiz_attempts' => $totalQuizAttempts,
                'quiz_completion_rate' => $totalQuizAttempts > 0
                    ? round(($completedQuizAttempts / $totalQuizAttempts) * 100)
                    : 0,
                'documents_count' => $user->documents()->count(),
            ],
        ];
    }
}
