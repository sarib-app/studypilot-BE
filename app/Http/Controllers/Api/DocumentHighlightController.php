<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Document;
use App\Models\DocumentHighlight;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DocumentHighlightController extends Controller
{
    public function index(Request $request, Document $document): JsonResponse
    {
        abort_if($document->user_id !== $request->user()->id, 404);

        return response()->json($document->highlights()->orderBy('page_number')->get());
    }

    public function store(Request $request, Document $document): JsonResponse
    {
        abort_if($document->user_id !== $request->user()->id, 404);

        $validated = $request->validate([
            'page_number' => ['required', 'integer', 'min:1'],
            'text' => ['required', 'string'],
            'rects' => ['required', 'array', 'min:1'],
            'rects.*.x' => ['required', 'numeric'],
            'rects.*.y' => ['required', 'numeric'],
            'rects.*.width' => ['required', 'numeric'],
            'rects.*.height' => ['required', 'numeric'],
        ]);

        $highlight = $document->highlights()->create($validated);

        return response()->json($highlight, 201);
    }

    public function destroy(Request $request, DocumentHighlight $highlight): JsonResponse
    {
        abort_if($highlight->document->user_id !== $request->user()->id, 404);

        $highlight->delete();

        return response()->json(['message' => 'Highlight deleted.']);
    }
}
