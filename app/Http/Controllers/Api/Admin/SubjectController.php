<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Subject;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Manages the GLOBAL (user_id = null) subject list — the same list every student picks from
 * during onboarding and that /subjects already serves publicly. */
class SubjectController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json(
            Subject::whereNull('user_id')
                ->with(['topics' => fn ($q) => $q->withCount(['learningContent as content_count', 'questions as questions_count'])])
                ->orderBy('name')
                ->get()
        );
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255', 'unique:subjects,name'],
            'color_key' => ['nullable', 'string', 'max:50'],
        ]);

        $subject = Subject::create($validated);

        return response()->json($subject, 201);
    }

    public function update(Request $request, Subject $subject): JsonResponse
    {
        abort_if($subject->user_id !== null, 404);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255', 'unique:subjects,name,'.$subject->id],
            'color_key' => ['nullable', 'string', 'max:50'],
        ]);

        $subject->update($validated);

        return response()->json($subject);
    }

    public function destroy(Subject $subject): JsonResponse
    {
        abort_if($subject->user_id !== null, 404);
        $subject->delete();

        return response()->json(['message' => 'Subject deleted.']);
    }
}
