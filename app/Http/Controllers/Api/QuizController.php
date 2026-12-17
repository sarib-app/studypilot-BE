<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\QuizAttempt;
use App\Services\BadgeService;
use App\Services\QuizService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class QuizController extends Controller
{
    public function __construct(
        private readonly BadgeService $badges,
        private readonly QuizService $quizzes,
    ) {
    }

    /** Starts a quiz from a random sample of the subject's question bank — see
     * QuizService::startFromPool() for the sampling/repeat-avoidance rules. */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'subject_id' => ['required', 'integer', 'exists:subjects,id'],
            'topic_id' => ['nullable', 'integer', 'exists:topics,id'],
            // Not restricted to exactly 5/10/15 — the client shrinks to the real pool size when
            // it's smaller than 5 (e.g. a brand-new topic with only 3 questions seeded so far).
            'question_count' => ['required', 'integer', 'min:1', 'max:15'],
        ]);

        $attempt = $this->quizzes->startFromPool(
            $request->user(),
            $validated['subject_id'],
            $validated['topic_id'] ?? null,
            $validated['question_count'],
        );

        return response()->json($this->quizzes->presentForTaking($attempt), 201);
    }

    /** Past attempts to browse back to — Stefan's ask, not in the original MVP spec (which only
     * covered the immediate post-quiz summary/review), but mirrors SessionController::history()'s
     * existing pattern exactly. */
    public function history(Request $request): JsonResponse
    {
        $validated = $request->validate(['subject_id' => ['nullable', 'integer', 'exists:subjects,id']]);

        $attempts = QuizAttempt::where('user_id', $request->user()->id)
            ->where('status', 'completed')
            // Lets the subject/Locker screen show "have I attempted this before" inline, not just
            // the flat account-wide Quiz History list.
            ->when($validated['subject_id'] ?? null, fn ($q, $subjectId) => $q->where('subject_id', $subjectId))
            ->with(['subject', 'topic'])
            ->orderByDesc('completed_at')
            ->paginate(20);

        return response()->json($attempts);
    }

    public function show(Request $request, QuizAttempt $quiz): JsonResponse
    {
        $this->authorizeOwner($request, $quiz);

        return response()->json(
            $quiz->status === 'completed' ? $this->presentResults($quiz) : $this->quizzes->presentForTaking($quiz)
        );
    }

    /** Free navigation + answer changes until submit, per spec — this can be called repeatedly
     * for the same question. */
    public function answer(Request $request, QuizAttempt $quiz): JsonResponse
    {
        $this->authorizeOwner($request, $quiz);

        if ($quiz->status !== 'in_progress') {
            throw ValidationException::withMessages(['status' => ['This quiz has already been submitted.']]);
        }

        $validated = $request->validate([
            'question_id' => ['required', 'integer'],
            'selected_choice_id' => ['nullable', 'integer', 'exists:question_choices,id'],
        ]);

        $answer = $quiz->answers()->where('question_id', $validated['question_id'])->firstOrFail();
        $answer->update(['selected_choice_id' => $validated['selected_choice_id'] ?? null]);

        return response()->json($answer);
    }

    public function submit(Request $request, QuizAttempt $quiz): JsonResponse
    {
        $this->authorizeOwner($request, $quiz);

        if ($quiz->status !== 'in_progress') {
            throw ValidationException::withMessages(['status' => ['This quiz has already been submitted.']]);
        }

        $validated = $request->validate(['local_date' => ['nullable', 'date_format:Y-m-d']]);

        DB::transaction(function () use ($quiz) {
            $quiz->load('answers.question.choices');

            $score = 0;
            foreach ($quiz->answers as $answer) {
                $correctChoiceId = $answer->question->choices->firstWhere('is_correct', true)?->id;
                $isCorrect = $answer->selected_choice_id !== null && $answer->selected_choice_id === $correctChoiceId;
                $answer->update(['is_correct' => $isCorrect]);
                $score += $isCorrect ? 1 : 0;
            }

            $quiz->update([
                'score' => $score,
                'accuracy' => (int) round(($score / max(1, $quiz->question_count)) * 100),
                'status' => 'completed',
                'completed_at' => now(),
            ]);
        });

        if ($validated['local_date'] ?? null) {
            $quiz->update(['local_date' => $validated['local_date']]);
        } else {
            $quiz->update(['local_date' => now()->toDateString()]);
        }

        $user = $request->user();
        $newlyAwarded = $this->badges->evaluateFor($user);
        $quizClimber = $this->badges->checkQuizClimber($user, $quiz->fresh());
        if ($quizClimber) {
            $newlyAwarded->push($quizClimber);
        }

        return response()->json([
            ...$this->presentResults($quiz->fresh()),
            'newly_awarded_badges' => $newlyAwarded->map(fn ($b) => ['slug' => $b->slug, 'name' => $b->name, 'description' => $b->description])->values(),
        ]);
    }

    /** Summary + full review, both per the spec's two-step results flow — the mobile client
     * just decides which parts of this to render first. */
    private function presentResults(QuizAttempt $quiz): array
    {
        $quiz->load('answers.question.choices', 'subject', 'topic');

        $byTopic = $quiz->answers->groupBy(fn ($a) => $a->question->topic_id ?? 'general')
            ->map(fn ($answers) => [
                'correct' => $answers->where('is_correct', true)->count(),
                'total' => $answers->count(),
            ]);

        return [
            'id' => $quiz->id,
            'subject_id' => $quiz->subject_id,
            'topic_id' => $quiz->topic_id,
            'question_count' => $quiz->question_count,
            'score' => $quiz->score,
            'accuracy' => $quiz->accuracy,
            'status' => $quiz->status,
            'topic_breakdown' => $byTopic->values(),
            'review' => $quiz->answers->map(fn ($answer) => [
                'question_id' => $answer->question_id,
                'prompt' => $answer->question->prompt,
                'explanation' => $answer->question->explanation,
                'is_correct' => $answer->is_correct,
                'selected_choice_id' => $answer->selected_choice_id,
                'choices' => $answer->question->choices->map(fn ($c) => [
                    'id' => $c->id,
                    'text' => $c->text,
                    'is_correct' => $c->is_correct,
                ])->values(),
            ])->values(),
        ];
    }

    private function authorizeOwner(Request $request, QuizAttempt $quiz): void
    {
        abort_if($quiz->user_id !== $request->user()->id, 404);
    }
}
