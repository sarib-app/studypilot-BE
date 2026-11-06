<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\LearningContent;
use App\Models\Topic;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

class LearningContentController extends Controller
{
    private const MAX_FILE_BYTES = 20 * 1024 * 1024; // Same 20MB limit as student document uploads.

    public function index(Topic $topic): JsonResponse
    {
        return response()->json($topic->learningContent);
    }

    public function store(Request $request, Topic $topic): JsonResponse
    {
        $validated = $request->validate([
            'type' => ['required', 'in:note,video,flashcard,document'],
            'title' => ['required', 'string', 'max:255'],
            'body' => ['nullable', 'string'],
            'file' => ['required_if:type,document', 'nullable', 'file', 'mimes:pdf', 'max:' . (self::MAX_FILE_BYTES / 1024)],
        ]);

        $nextPosition = $topic->learningContent()->max('position') + 1;

        $attributes = [
            'type' => $validated['type'],
            'title' => $validated['title'],
            'position' => $nextPosition,
        ];

        if ($validated['type'] === 'document') {
            $file = $request->file('file');
            $path = $file->storeAs('learning-content', Str::uuid() . '.pdf', 'local');
            $attributes['file_path'] = $path;
            $attributes['original_filename'] = $file->getClientOriginalName();
            $attributes['size_bytes'] = $file->getSize();
        } else {
            $attributes['body'] = $validated['body'] ?? null;
        }

        $content = $topic->learningContent()->create($attributes);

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

    public function download(LearningContent $content): StreamedResponse
    {
        abort_if($content->type !== 'document' || ! $content->file_path, 404);

        return Storage::disk('local')->download($content->file_path, $content->original_filename ?? 'document.pdf');
    }

    public function destroy(LearningContent $content): JsonResponse
    {
        if ($content->file_path) {
            Storage::disk('local')->delete($content->file_path);
        }
        $content->delete();

        return response()->json(['message' => 'Content deleted.']);
    }
}
