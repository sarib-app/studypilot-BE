<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\StudySession;
use App\Models\Subject;
use App\Services\BadgeService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class SessionController extends Controller
{
    public function __construct(private readonly BadgeService $badges)
    {
    }

    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        StudySession::flipOverdue($user->id);

        $query = StudySession::where('user_id', $user->id)->with('subject');

        if ($request->string('view')->value() === 'week') {
            $date = $request->filled('date') ? $request->date('date') : now();
            [$start, $end] = StudySession::weekRange($date);
            $query->whereBetween('scheduled_at', [$start, $end]);
        } else {
            $date = $request->filled('date') ? $request->date('date') : now();
            $query->whereDate('scheduled_at', $date);
        }

        return response()->json($query->orderBy('scheduled_at')->get());
    }

    /** Full session log, newest first — distinct from index() above, which is always scoped to
     * a single day or week for the Plan screen. Defaults to completed-only when the client
     * omits `status` (the original behaviour, before subject/status/date-range filters existed
     * here); the client sends that default explicitly rather than this endpoint assuming it, so
     * "show all statuses" is simply omitting the param instead of needing a magic sentinel. */
    public function history(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'subject_id' => ['nullable', 'integer', 'exists:subjects,id'],
            'status' => ['nullable', 'in:planned,in_progress,completed,missed'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
        ]);

        $sessions = StudySession::where('user_id', $request->user()->id)
            ->when($validated['status'] ?? null, fn ($q, $status) => $q->where('status', $status))
            ->when($validated['subject_id'] ?? null, fn ($q, $subjectId) => $q->where('subject_id', $subjectId))
            ->when($validated['from'] ?? null, fn ($q, $from) => $q->whereDate('scheduled_at', '>=', $from))
            ->when($validated['to'] ?? null, fn ($q, $to) => $q->whereDate('scheduled_at', '<=', $to))
            ->with('subject')
            ->orderByDesc('scheduled_at')
            ->paginate(20);

        return response()->json($sessions);
    }

    public function show(Request $request, StudySession $session): JsonResponse
    {
        $this->authorizeOwner($request, $session);

        return response()->json($session->load('subject'));
    }

    /** Lets Cockpit recover a session that's still in_progress after the app was fully
     * terminated and relaunched — a cold start has no route param to tell it which session to
     * resume, so without this it fell back to the "pick a subject" screen even though a real
     * session was still running server-side. */
    public function active(Request $request): JsonResponse
    {
        $session = StudySession::where('user_id', $request->user()->id)
            ->where('status', 'in_progress')
            ->with('subject')
            ->first();

        return response()->json($session);
    }

    public function store(Request $request): JsonResponse
    {
        $user = $request->user();
        $validated = $this->validateSession($request);
        $this->authorizeSubject($user->id, $validated['subject_id']);

        $session = StudySession::create([...$validated, 'user_id' => $user->id]);

        return response()->json($session->load('subject'), 201);
    }

    public function update(Request $request, StudySession $session): JsonResponse
    {
        $this->authorizeOwner($request, $session);

        $validated = $this->validateSession($request);
        $this->authorizeSubject($request->user()->id, $validated['subject_id']);

        // Editing a missed session (rescheduling it) means trying again — it shouldn't stay
        // stuck as "missed" just because its scheduled_at moved into the future.
        if ($session->status === 'missed') {
            $validated['status'] = 'planned';
        }

        $session->update($validated);

        return response()->json($session->load('subject'));
    }

    public function destroy(Request $request, StudySession $session): JsonResponse
    {
        $this->authorizeOwner($request, $session);
        $session->delete();

        return response()->json(['message' => 'Session deleted.']);
    }

    public function start(Request $request, StudySession $session): JsonResponse
    {
        $this->authorizeOwner($request, $session);

        if (! in_array($session->status, ['planned', 'missed'], true)) {
            throw ValidationException::withMessages([
                'status' => ["Can't start a session that is already {$session->status}."],
            ]);
        }

        // Without this, nothing stopped a student from starting a second session while a first
        // one was still in_progress (e.g. backgrounding Cockpit and tapping Start on a different
        // planned session) — both would run simultaneously and silently double-count study time.
        $alreadyActive = StudySession::where('user_id', $request->user()->id)
            ->where('status', 'in_progress')
            ->where('id', '!=', $session->id)
            ->with('subject')
            ->first();

        if ($alreadyActive) {
            return response()->json([
                'message' => 'You already have an active session running.',
                'active_session' => $alreadyActive,
            ], 409);
        }

        $session->update(['status' => 'in_progress', 'started_at' => now()]);

        return response()->json($session->load('subject'));
    }

    public function complete(Request $request, StudySession $session): JsonResponse
    {
        $this->authorizeOwner($request, $session);

        // "missed" is allowed too — that's how the Plan screen's "Mark complete" retroactively
        // logs a session that was never live-started (actual_minutes then just mirrors the plan).
        if (! in_array($session->status, ['in_progress', 'missed'], true)) {
            throw ValidationException::withMessages([
                'status' => ["Can't complete a session that is {$session->status}."],
            ]);
        }

        $validated = $request->validate([
            // 0 is allowed — that's what a retroactive "Mark complete" on a missed session sends,
            // since it never actually ran the timer and shouldn't be credited real study time.
            'actual_minutes' => ['required', 'integer', 'min:0', 'max:600'],
            'reflection' => ['nullable', 'string', 'max:2000'],
            'local_date' => ['nullable', 'date_format:Y-m-d'],
        ]);

        $session->update([
            'status' => 'completed',
            'completed_at' => now(),
            'actual_minutes' => $validated['actual_minutes'],
            'reflection' => $validated['reflection'] ?? null,
            'local_date' => $validated['local_date'] ?? now()->toDateString(),
        ]);

        // 1 XP per minute studied — simple and transparent; not part of the original MVP spec,
        // added per Stefan's Phase 3 review feedback. Level = floor(xp / 1000) + 1.
        $request->user()->increment('xp', $validated['actual_minutes']);

        $newlyAwarded = $this->badges->evaluateFor($request->user());

        return response()->json([
            ...$session->load('subject')->toArray(),
            'newly_awarded_badges' => $newlyAwarded->map(fn ($b) => ['slug' => $b->slug, 'name' => $b->name, 'description' => $b->description])->values(),
        ]);
    }

    /** Attaches a reflection after the fact — used by the completion screen, which completes the
     * session immediately on load (so streak/goal feedback there is real, not projected) and only
     * attaches the optional feeling chip once the user picks one and taps Done. */
    public function reflect(Request $request, StudySession $session): JsonResponse
    {
        $this->authorizeOwner($request, $session);

        $validated = $request->validate([
            'reflection' => ['nullable', 'string', 'max:2000'],
        ]);

        $session->update(['reflection' => $validated['reflection'] ?? null]);

        return response()->json($session->load('subject'));
    }

    /** Duplicates every session from last week onto the corresponding day this week, as fresh planned sessions. */
    public function copyLastWeek(Request $request): JsonResponse
    {
        $user = $request->user();
        [$lastStart, $lastEnd] = StudySession::weekRange(now()->subWeek());

        $lastWeekSessions = StudySession::where('user_id', $user->id)
            ->whereBetween('scheduled_at', [$lastStart, $lastEnd])
            ->get();

        $copies = $lastWeekSessions->map(fn (StudySession $session) => [
            'user_id' => $user->id,
            'subject_id' => $session->subject_id,
            'topic' => $session->topic,
            'scheduled_at' => $session->scheduled_at->copy()->addWeek(),
            'duration_minutes' => $session->duration_minutes,
            'status' => 'planned',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        if ($copies->isNotEmpty()) {
            StudySession::insert($copies->all());
        }

        return response()->json(['copied' => $copies->count()]);
    }

    private function validateSession(Request $request): array
    {
        return $request->validate([
            'subject_id' => ['required', 'integer'],
            'topic' => ['nullable', 'string', 'max:255'],
            // A grace window, not a strict "after now" — Quick 25 schedules for the exact
            // instant it's tapped so it can start right away, and by the time that request
            // reaches the server, real "now" has already ticked past the timestamp the app
            // sent. Still blocks genuinely past-dated scheduling (yesterday, hours ago, etc).
            'scheduled_at' => ['required', 'date', 'after:' . now()->subMinutes(5)->toIso8601String()],
            'duration_minutes' => ['required', 'integer', 'min:5', 'max:240'],
        ]);
    }

    /** A subject_id must be a global subject or one this user owns — never someone else's custom subject. */
    private function authorizeSubject(int $userId, int $subjectId): void
    {
        $subject = Subject::find($subjectId);

        if (! $subject || ($subject->user_id !== null && $subject->user_id !== $userId)) {
            throw ValidationException::withMessages([
                'subject_id' => ['This subject is not available to you.'],
            ]);
        }
    }

    private function authorizeOwner(Request $request, StudySession $session): void
    {
        abort_if($session->user_id !== $request->user()->id, 404);
    }
}
