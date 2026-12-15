<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Subject;
use App\Services\AiService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;

class AiQuestionController extends Controller
{
    public function __construct(private readonly AiService $ai)
    {
    }

    /** Drafts questions only — nothing is persisted here. The admin reviews/edits the draft in
     * the UI and saves the ones they want via the existing QuestionController::store, exactly
     * as if they'd typed them in by hand. */
    public function generate(Request $request, Subject $subject): JsonResponse
    {
        $validated = $request->validate([
            'topic_id' => ['nullable', 'integer', 'exists:topics,id'],
            'topic_name' => ['required', 'string', 'max:255'],
            'grade_year' => ['nullable', 'string', 'max:50'],
            'count' => ['integer', 'min:1', 'max:10'],
        ]);

        try {
            $questions = $this->ai->generateQuizQuestions(
                $subject->name,
                $validated['topic_name'],
                $validated['grade_year'] ?? null,
                $validated['count'] ?? 5,
            );
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 503);
        }

        return response()->json(['questions' => $questions]);
    }
}
