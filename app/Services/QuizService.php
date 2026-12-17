<?php

namespace App\Services;

use App\Models\QuizAttempt;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class QuizService
{
    /** Picks a random set of questions from the subject (optionally scoped to one topic),
     * shrinking the requested count to what the bank actually has and skipping questions used in
     * the user's last attempt on this same subject/topic where the pool is big enough to avoid
     * repeats — both exactly per the spec's quiz-start and retry rules. */
    public function startFromPool(User $user, int $subjectId, ?int $topicId, int $requestedCount): QuizAttempt
    {
        $poolIds = \App\Models\Question::where('subject_id', $subjectId)
            ->when($topicId, fn ($q, $id) => $q->where('topic_id', $id))
            ->pluck('id');

        if ($poolIds->isEmpty()) {
            throw ValidationException::withMessages(['subject_id' => ['No questions are available for this selection yet.']]);
        }

        $recentlyUsed = QuizAttempt::where('user_id', $user->id)
            ->where('subject_id', $subjectId)
            ->where('topic_id', $topicId)
            ->where('status', 'completed')
            ->latest('completed_at')
            ->first()
            ?->answers()->pluck('question_id') ?? collect();

        $questionCount = min($requestedCount, $poolIds->count());

        $avoidingRepeats = $poolIds->diff($recentlyUsed);
        $candidateIds = $avoidingRepeats->count() >= $questionCount ? $avoidingRepeats : $poolIds;

        $selectedIds = $candidateIds->shuffle()->take($questionCount)->values()->all();

        return $this->createAttempt($user, $subjectId, $topicId, $selectedIds);
    }

    /** Starts a quiz from an explicit, already-chosen list of question ids, in order — e.g. the
     * exact questions Pilot just generated on-demand about whatever the student just asked, so
     * they don't get diluted into a random sample of the whole subject's question bank. */
    public function startFromQuestionIds(User $user, int $subjectId, ?int $topicId, array $questionIds): QuizAttempt
    {
        return $this->createAttempt($user, $subjectId, $topicId, $questionIds);
    }

    private function createAttempt(User $user, int $subjectId, ?int $topicId, array $questionIds): QuizAttempt
    {
        return DB::transaction(function () use ($user, $subjectId, $topicId, $questionIds) {
            $attempt = QuizAttempt::create([
                'user_id' => $user->id,
                'subject_id' => $subjectId,
                'topic_id' => $topicId,
                'question_count' => count($questionIds),
                'status' => 'in_progress',
                'started_at' => now(),
            ]);

            foreach ($questionIds as $i => $questionId) {
                $attempt->answers()->create(['question_id' => $questionId, 'position' => $i]);
            }

            return $attempt;
        });
    }

    /** Questions + choices, with is_correct stripped so an in-progress quiz can't be peeked at. */
    public function presentForTaking(QuizAttempt $quiz): array
    {
        $quiz->load('answers.question.choices');

        return [
            'id' => $quiz->id,
            'subject_id' => $quiz->subject_id,
            'topic_id' => $quiz->topic_id,
            'question_count' => $quiz->question_count,
            'status' => $quiz->status,
            'questions' => $quiz->answers->map(fn ($answer) => [
                'question_id' => $answer->question_id,
                'position' => $answer->position,
                'prompt' => $answer->question->prompt,
                'selected_choice_id' => $answer->selected_choice_id,
                'choices' => $answer->question->choices->map(fn ($c) => ['id' => $c->id, 'text' => $c->text])->values(),
            ])->values(),
        ];
    }
}
