<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\StudySession;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProgressController extends Controller
{
    private const DAILY_BREAKDOWN_DAYS = 14;

    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        StudySession::flipOverdue($user->id);

        // offset=0 is the 14 days ending today; offset=1 the 14 days before that, and so on —
        // lets the Progress screen page backward through history. The headline stats (streak,
        // this week's hours/goal) always reflect right now regardless of which window is being
        // browsed, same as Home.
        $offset = max(0, (int) $request->integer('offset'));
        $windowEnd = Carbon::today()->subDays($offset * self::DAILY_BREAKDOWN_DAYS);

        return response()->json([
            'streak_days' => StudySession::currentStreakFor($user),
            ...StudySession::weeklyStatsFor($user),
            'days' => StudySession::dailyMinutesFor($user, self::DAILY_BREAKDOWN_DAYS, $windowEnd),
            'subjects' => $this->subjectBreakdownFor($user),
        ]);
    }

    /** All-time completed minutes per subject, most-studied first — the data behind the
     * Progress tab's subject-level progress bars from spec 8.3. */
    private function subjectBreakdownFor($user): array
    {
        return StudySession::where('user_id', $user->id)
            ->where('status', 'completed')
            ->selectRaw('subject_id, SUM(actual_minutes) as minutes')
            ->groupBy('subject_id')
            ->having('minutes', '>', 0)
            ->orderByDesc('minutes')
            ->with('subject:id,name,color_key')
            ->get()
            ->map(fn ($row) => [
                'subject' => $row->subject,
                'minutes' => (int) $row->minutes,
            ])
            ->values()
            ->all();
    }
}
