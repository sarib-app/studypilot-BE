<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Document;
use App\Models\Subject;
use App\Models\User;
use App\Services\AiService;
use App\Services\AiUsageService;
use App\Services\QuizService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class AiController extends Controller
{
    public function __construct(
        private readonly AiService $ai,
        private readonly QuizService $quizzes,
        private readonly AiUsageService $usage,
    ) {
    }

    /** Shared 429 shape for both AI-generation endpoints — same {'message': ...} convention the
     * 503 "AI unavailable" responses already use, so the frontend's existing error parsing
     * (fieldErrors) doesn't need a new shape to handle. */
    private function usageLimitResponse(): JsonResponse
    {
        return response()->json([
            'message' => "You've reached today's AI usage limit — try again tomorrow.",
        ], 429);
    }

    /** Lets the app show a "X/Y today" usage badge before the student has asked anything this
     * session, instead of only learning the count after their first AI call. */
    public function usage(Request $request): JsonResponse
    {
        return response()->json($this->usage->usageFor($request->user()));
    }

    /** The in-session "Need Help" ask — grade-level-general text answer, with an optional real
     * web link to existing tutorial material. */
    public function ask(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'question' => ['required', 'string', 'max:2000'],
            'response_format' => ['required', 'in:short,paragraph,step_by_step'],
            'include_reference' => ['required', 'boolean'],
            // document_id: student picked one specific upload to ask about.
            // subject_id (no document_id): no specific doc picked — consider their recent
            // uploads for this subject, so a general question can still draw on their notes.
            'document_id' => ['nullable', 'integer'],
            'subject_id' => ['nullable', 'integer', 'exists:subjects,id'],
        ]);

        $usage = $this->usage->tryConsume($request->user());
        if ($usage === null) {
            return $this->usageLimitResponse();
        }

        $documents = $this->resolveDocuments($request->user(), $validated['document_id'] ?? null, $validated['subject_id'] ?? null);

        try {
            $result = $this->ai->answerQuestion(
                $validated['question'],
                $request->user()->grade_year,
                $validated['response_format'],
                $validated['include_reference'],
                $documents,
            );
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 503);
        }

        return response()->json([...$result, 'usage' => $usage]);
    }

    /** Saves the question + Pilot's answer (and reference link, if any) straight into the
     * student's Locker as a typed note — reuses the existing Document model/table as-is. */
    public function saveNote(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'question' => ['required', 'string'],
            'answer' => ['required', 'string'],
            'reference_url' => ['nullable', 'string', 'max:2000'],
            'reference_title' => ['nullable', 'string', 'max:255'],
            'subject_id' => ['required', 'integer', 'exists:subjects,id'],
            'topic_id' => ['nullable', 'integer', 'exists:topics,id'],
        ]);

        $body = "Q: {$validated['question']}\n\n{$validated['answer']}";
        if (! empty($validated['reference_url'])) {
            $body .= "\n\nReference: " . ($validated['reference_title'] ?? $validated['reference_url']) . "\n" . $validated['reference_url'];
        }

        $document = Document::create([
            'user_id' => $request->user()->id,
            'subject_id' => $validated['subject_id'],
            'topic_id' => $validated['topic_id'] ?? null,
            'type' => 'typed_note',
            'title' => 'Pilot: ' . mb_strimwidth($validated['question'], 0, 60, '…'),
            'body' => $body,
            'size_bytes' => strlen($body),
        ]);

        return response()->json($document->load(['subject', 'topic']), 201);
    }

    /** On-demand AI-generated quiz on the just-asked-about topic. Real Question/QuestionChoice
     * rows get created — the same tables the admin bank and the existing quiz-taking flow
     * already use — and the returned quiz attempt is started from exactly those generated
     * questions (QuizService::startFromQuestionIds), not a random sample of the subject's whole
     * bank, so normal time/activity/badge tracking applies exactly like it already does for any
     * bank quiz. */
    public function generateQuiz(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'subject_id' => ['required', 'integer', 'exists:subjects,id'],
            'topic_id' => ['nullable', 'integer', 'exists:topics,id'],
            'topic_name' => ['required', 'string', 'max:255'],
            'question_count' => ['integer', 'min:1', 'max:10'],
            'document_id' => ['nullable', 'integer'],
        ]);

        $usage = $this->usage->tryConsume($request->user());
        if ($usage === null) {
            return $this->usageLimitResponse();
        }

        $subject = Subject::findOrFail($validated['subject_id']);
        $count = $validated['question_count'] ?? 5;
        $documents = $this->resolveDocuments($request->user(), $validated['document_id'] ?? null, $validated['subject_id']);

        try {
            $generated = $this->ai->generateQuizQuestions(
                $subject->name,
                $validated['topic_name'],
                $request->user()->grade_year,
                $count,
                $documents,
            );
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 503);
        }

        if (empty($generated)) {
            return response()->json(['message' => "Pilot couldn't come up with questions for that just now — try again."], 503);
        }

        $createdIds = DB::transaction(function () use ($subject, $validated, $generated) {
            $ids = [];
            foreach ($generated as $q) {
                $question = $subject->questions()->create([
                    'topic_id' => $validated['topic_id'] ?? null,
                    'prompt' => $q['prompt'],
                    'explanation' => $q['explanation'] ?? null,
                ]);
                foreach ($q['choices'] as $i => $choice) {
                    $question->choices()->create([
                        'text' => $choice['text'],
                        'is_correct' => $choice['is_correct'],
                        'position' => $i,
                    ]);
                }
                $ids[] = $question->id;
            }

            return $ids;
        });

        // Start the quiz from exactly these just-generated questions, not a random sample of the
        // whole subject's bank — otherwise the student can end up quizzed on unrelated questions
        // instead of the topic they just asked Pilot about.
        $attempt = $this->quizzes->startFromQuestionIds(
            $request->user(),
            $subject->id,
            $validated['topic_id'] ?? null,
            $createdIds,
        );

        return response()->json([...$this->quizzes->presentForTaking($attempt), 'usage' => $usage], 201);
    }

    /** A specific document the student picked takes priority; otherwise, for a general question,
     * fall back to their most recent uploads in that subject so Pilot can still draw on their
     * notes without them having to pick one. Capped to 5 docs — AiService further caps the total
     * character budget, so this is just about not querying/looping an unbounded amount up front.
     *
     * @return list<array{title: string, text: string}>
     */
    private function resolveDocuments(User $user, ?int $documentId, ?int $subjectId): array
    {
        if ($documentId) {
            $document = Document::where('user_id', $user->id)->find($documentId);

            return $document && filled($document->textForAi())
                ? [['title' => $document->title, 'text' => $document->textForAi()]]
                : [];
        }

        if (! $subjectId) {
            return [];
        }

        return Document::where('user_id', $user->id)
            ->where('subject_id', $subjectId)
            ->latest()
            ->take(5)
            ->get()
            ->map(fn (Document $d) => ['title' => $d->title, 'text' => $d->textForAi()])
            ->filter(fn (array $d) => filled($d['text']))
            ->values()
            ->all();
    }
}
