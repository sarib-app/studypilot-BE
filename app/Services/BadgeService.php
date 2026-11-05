<?php

namespace App\Services;

use App\Models\Badge;
use App\Models\QuizAttempt;
use App\Models\StudySession;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Awards are derived, never manually editable (per the spec's data-model note) — this is the
 * only place that writes a user_badges row. Call awardIfMissing() after any event that could
 * newly satisfy a badge condition (session complete, quiz submit); it's a no-op for a badge the
 * user already has, so it's safe to call unconditionally rather than tracking "did this already
 * happen" state elsewhere.
 */
class BadgeService
{
    /** Re-checks the state-based badges (everything except quiz_climber, which needs the specific
     * attempt that triggered it) and returns any newly awarded this call. */
    public function evaluateFor(User $user): Collection
    {
        $newlyAwarded = collect();

        $completedSessions = StudySession::where('user_id', $user->id)
            ->where('status', 'completed')
            ->count();

        if ($completedSessions >= 1) {
            $this->awardIfMissing($user, 'first_flight', $newlyAwarded);
        }

        if ($completedSessions >= 5) {
            $this->awardIfMissing($user, 'focused_flyer', $newlyAwarded);
        }

        if (StudySession::currentStreakFor($user) >= 7) {
            $this->awardIfMissing($user, 'seven_day_streak', $newlyAwarded);
        }

        $weeklyStats = StudySession::weeklyStatsFor($user);
        if ($weeklyStats['weekly_goal_hours'] > 0 && $weeklyStats['weekly_goal_progress'] >= 1) {
            $this->awardIfMissing($user, 'goal_getter', $newlyAwarded);
        }

        $completedQuizzes = QuizAttempt::where('user_id', $user->id)
            ->where('status', 'completed')
            ->count();

        if ($completedQuizzes >= 10) {
            $this->awardIfMissing($user, 'practice_pilot', $newlyAwarded);
        }

        return $newlyAwarded;
    }

    /** Called right after a quiz attempt is marked completed. Compares against the user's best
     * prior score on the same subject (+ topic, if set) — the plainest reading of "improved a
     * quiz score" the spec gives us. */
    public function checkQuizClimber(User $user, QuizAttempt $attempt): ?Badge
    {
        $previousBest = QuizAttempt::where('user_id', $user->id)
            ->where('subject_id', $attempt->subject_id)
            ->where('topic_id', $attempt->topic_id)
            ->where('status', 'completed')
            ->where('id', '!=', $attempt->id)
            ->max('accuracy');

        if ($previousBest !== null && $attempt->accuracy > $previousBest) {
            $newlyAwarded = collect();
            $this->awardIfMissing($user, 'quiz_climber', $newlyAwarded);

            return $newlyAwarded->first();
        }

        return null;
    }

    private function awardIfMissing(User $user, string $slug, Collection $newlyAwarded): void
    {
        $badge = Badge::where('slug', $slug)->first();
        if (! $badge) {
            return;
        }

        $alreadyHas = $user->userBadges()->where('badge_id', $badge->id)->exists();
        if ($alreadyHas) {
            return;
        }

        $user->userBadges()->create(['badge_id' => $badge->id, 'awarded_at' => now()]);
        $newlyAwarded->push($badge);
    }
}
