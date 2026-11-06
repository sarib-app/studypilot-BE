<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Document;
use App\Models\QuizAttempt;
use App\Models\StudySession;
use App\Models\Subject;
use App\Models\User;
use Illuminate\Http\JsonResponse;

class DashboardController extends Controller
{
    /** Headline numbers for the admin overview screen — per spec 10.1: active students,
     * completed sessions / total study time, quiz attempts / completion rate, plus secondary
     * content-activity figures. Every figure here has a matching management screen to link to. */
    public function overview(): JsonResponse
    {
        $totalStudents = User::where('role', 'student')->count();

        // "Active" = studied or quizzed at least once in the last 30 days — the plainest reading
        // of the spec's "Active Students" without a firmer definition to go on.
        $activeStudentIds = StudySession::where('status', 'completed')
            ->where('completed_at', '>=', now()->subDays(30))
            ->pluck('user_id')
            ->merge(
                QuizAttempt::where('status', 'completed')
                    ->where('completed_at', '>=', now()->subDays(30))
                    ->pluck('user_id')
            )
            ->unique()
            ->count();

        $completedSessions = StudySession::where('status', 'completed')->count();
        $totalStudyMinutes = (int) StudySession::where('status', 'completed')->sum('actual_minutes');

        $totalQuizAttempts = QuizAttempt::count();
        $completedQuizAttempts = QuizAttempt::where('status', 'completed')->count();
        $quizCompletionRate = $totalQuizAttempts > 0
            ? round(($completedQuizAttempts / $totalQuizAttempts) * 100)
            : 0;

        return response()->json([
            'total_students' => $totalStudents,
            'active_students_30d' => $activeStudentIds,
            'completed_sessions' => $completedSessions,
            'total_study_minutes' => $totalStudyMinutes,
            'total_quiz_attempts' => $totalQuizAttempts,
            'quiz_completion_rate' => $quizCompletionRate,
            'total_subjects' => Subject::whereNull('user_id')->count(),
            'total_documents' => Document::count(),
            'recent_documents' => Document::with(['user:id,name,email', 'subject:id,name'])
                ->latest()
                ->limit(5)
                ->get(['id', 'user_id', 'subject_id', 'title', 'type', 'created_at']),
        ]);
    }
}
