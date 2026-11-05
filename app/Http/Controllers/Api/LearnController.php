<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Subject;
use App\Models\Topic;
use Illuminate\Http\JsonResponse;

class LearnController extends Controller
{
    /** Topics for a subject, with a content-type presence flag so the client can decide which
     * of Notes/Videos/Flashcards/Practice sub-tabs to show without a second round trip. */
    public function topics(Subject $subject): JsonResponse
    {
        $topics = $subject->topics()
            ->withCount([
                'learningContent as notes_count' => fn ($q) => $q->where('type', 'note'),
                'learningContent as videos_count' => fn ($q) => $q->where('type', 'video'),
                'learningContent as flashcards_count' => fn ($q) => $q->where('type', 'flashcard'),
                'questions as questions_count',
            ])
            ->get();

        return response()->json($topics);
    }

    public function content(Topic $topic): JsonResponse
    {
        $content = $topic->learningContent;

        return response()->json([
            'topic' => $topic,
            'notes' => $content->where('type', 'note')->values(),
            'videos' => $content->where('type', 'video')->values(),
            'flashcards' => $content->where('type', 'flashcard')->values(),
        ]);
    }
}
