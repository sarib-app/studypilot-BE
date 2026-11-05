<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Subject;
use App\Models\Topic;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TopicController extends Controller
{
    public function index(Subject $subject): JsonResponse
    {
        return response()->json($subject->topics);
    }

    public function store(Request $request, Subject $subject): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
        ]);

        $nextPosition = $subject->topics()->max('position') + 1;

        $topic = $subject->topics()->create([
            ...$validated,
            'position' => $nextPosition,
        ]);

        return response()->json($topic, 201);
    }

    public function update(Request $request, Topic $topic): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'position' => ['sometimes', 'required', 'integer', 'min:0'],
        ]);

        $topic->update($validated);

        return response()->json($topic);
    }

    public function destroy(Topic $topic): JsonResponse
    {
        $topic->delete();

        return response()->json(['message' => 'Topic deleted.']);
    }
}
