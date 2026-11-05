<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\LearningContent;
use App\Models\Topic;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class LearningContentController extends Controller
{
    public function index(Topic $topic): JsonResponse
    {
        return response()->json($topic->learningContent);
    }

    public function store(Request $request, Topic $topic): JsonResponse
    {
        $validated = $request->validate([
            'type' => ['required', 'in:note,video,flashcard'],
            'title' => ['required', 'string', 'max:255'],
            'body' => ['nullable', 'string'],
        ]);

        $nextPosition = $topic->learningContent()->max('position') + 1;

        $content = $topic->learningContent()->create([
            ...$validated,
            'position' => $nextPosition,
        ]);

        return response()->json($content, 201);
    }

    public function update(Request $request, LearningContent $content): JsonResponse
    {
        $validated = $request->validate([
            'title' => ['sometimes', 'required', 'string', 'max:255'],
            'body' => ['nullable', 'string'],
            'position' => ['sometimes', 'required', 'integer', 'min:0'],
        ]);

        $content->update($validated);

        return response()->json($content);
    }

    public function destroy(LearningContent $content): JsonResponse
    {
        $content->delete();

        return response()->json(['message' => 'Content deleted.']);
    }
}
