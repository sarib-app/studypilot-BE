<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\LearningContent;
use App\Models\Question;
use App\Models\Subject;
use App\Models\Topic;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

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
                'learningContent as documents_count' => fn ($q) => $q->where('type', 'document'),
                'questions as questions_count',
            ])
            ->get();

        return response()->json($topics);
    }

    /** How many questions a quiz on this selection could actually draw from — lets the quiz
     * setup screen shrink the 5/10/15 picker to what's really available, per spec, instead of
     * silently clamping only after the student taps Start. */
    public function questionPoolSize(Request $request, Subject $subject): JsonResponse
    {
        $count = Question::where('subject_id', $subject->id)
            ->when($request->filled('topic_id'), fn ($q) => $q->where('topic_id', $request->integer('topic_id')))
            ->count();

        return response()->json(['count' => $count]);
    }

    public function content(Topic $topic): JsonResponse
    {
        $content = $topic->learningContent;

        return response()->json([
            'topic' => $topic,
            'notes' => $content->where('type', 'note')->values(),
            'videos' => $content->where('type', 'video')->values(),
            'flashcards' => $content->where('type', 'flashcard')->values(),
            'documents' => $content->where('type', 'document')->values(),
        ]);
    }

    public function downloadContent(LearningContent $content): StreamedResponse
    {
        abort_if($content->type !== 'document' || ! $content->file_path, 404);

        return Storage::disk('local')->download($content->file_path, $content->original_filename ?? 'document.pdf');
    }
}
