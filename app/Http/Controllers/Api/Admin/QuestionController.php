<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Question;
use App\Models\Subject;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class QuestionController extends Controller
{
    public function index(Request $request, Subject $subject): JsonResponse
    {
        $query = $subject->questions()->with('choices');

        if ($request->filled('topic_id')) {
            $query->where('topic_id', $request->integer('topic_id'));
        }

        return response()->json($query->get());
    }

    public function store(Request $request, Subject $subject): JsonResponse
    {
        $validated = $this->validateQuestion($request);

        $question = DB::transaction(function () use ($subject, $validated) {
            $question = $subject->questions()->create([
                'topic_id' => $validated['topic_id'] ?? null,
                'prompt' => $validated['prompt'],
                'explanation' => $validated['explanation'] ?? null,
            ]);

            foreach ($validated['choices'] as $i => $choice) {
                $question->choices()->create([
                    'text' => $choice['text'],
                    'is_correct' => $choice['is_correct'],
                    'position' => $i,
                ]);
            }

            return $question;
        });

        return response()->json($question->load('choices'), 201);
    }

    public function update(Request $request, Question $question): JsonResponse
    {
        $validated = $this->validateQuestion($request);

        DB::transaction(function () use ($question, $validated) {
            $question->update([
                'topic_id' => $validated['topic_id'] ?? null,
                'prompt' => $validated['prompt'],
                'explanation' => $validated['explanation'] ?? null,
            ]);

            $question->choices()->delete();
            foreach ($validated['choices'] as $i => $choice) {
                $question->choices()->create([
                    'text' => $choice['text'],
                    'is_correct' => $choice['is_correct'],
                    'position' => $i,
                ]);
            }
        });

        return response()->json($question->load('choices'));
    }

    public function destroy(Question $question): JsonResponse
    {
        $question->delete();

        return response()->json(['message' => 'Question deleted.']);
    }

    /** Bulk CSV import. Expected columns: topic_id (optional), prompt, explanation (optional),
     * choice_1..choice_4, correct_choice (1-4). Returns per-row validation errors instead of
     * failing the whole file, per the spec's "downloadable template and per-row validation errors". */
    public function importCsv(Request $request, Subject $subject): JsonResponse
    {
        $request->validate(['file' => ['required', 'file', 'mimes:csv,txt']]);

        $rows = array_map('str_getcsv', file($request->file('file')->getRealPath()));
        $header = array_map('trim', array_shift($rows));

        $created = 0;
        $errors = [];

        foreach ($rows as $i => $row) {
            $rowNumber = $i + 2; // +1 for header, +1 for 1-indexing
            if (count(array_filter($row, fn ($cell) => trim((string) $cell) !== '')) === 0) {
                continue; // skip blank lines
            }

            // A row with MORE fields than the header (e.g. an unquoted comma inside a prompt
            // split it in two) used to crash array_combine and fail the whole import instead of
            // just this row — exactly the "per-row validation errors" this endpoint promises.
            if (count($row) > count($header)) {
                $errors[] = ['row' => $rowNumber, 'errors' => [
                    'format' => ['This row has more fields than the header — check for a comma inside a value that needs to be wrapped in quotes.'],
                ]];
                continue;
            }

            $data = array_combine($header, array_pad($row, count($header), null));

            try {
                $choices = [];
                for ($c = 1; $c <= 4; $c++) {
                    $text = trim((string) ($data["choice_{$c}"] ?? ''));
                    if ($text !== '') {
                        $choices[] = ['text' => $text, 'is_correct' => (int) ($data['correct_choice'] ?? 0) === $c];
                    }
                }

                $validated = validator([
                    'topic_id' => $data['topic_id'] ?: null,
                    'prompt' => trim((string) ($data['prompt'] ?? '')),
                    'explanation' => trim((string) ($data['explanation'] ?? '')) ?: null,
                    'choices' => $choices,
                ], [
                    'topic_id' => ['nullable', 'integer', 'exists:topics,id'],
                    'prompt' => ['required', 'string'],
                    'explanation' => ['nullable', 'string'],
                    'choices' => ['required', 'array', 'min:2'],
                    'choices.*.text' => ['required', 'string'],
                    'choices.*.is_correct' => ['boolean'],
                ])->validate();

                if (! collect($validated['choices'])->contains('is_correct', true)) {
                    throw ValidationException::withMessages(['correct_choice' => ['Exactly one choice must be marked correct.']]);
                }

                DB::transaction(function () use ($subject, $validated) {
                    $question = $subject->questions()->create([
                        'topic_id' => $validated['topic_id'],
                        'prompt' => $validated['prompt'],
                        'explanation' => $validated['explanation'],
                    ]);

                    foreach ($validated['choices'] as $idx => $choice) {
                        $question->choices()->create([...$choice, 'position' => $idx]);
                    }
                });

                $created++;
            } catch (ValidationException $e) {
                $errors[] = ['row' => $rowNumber, 'errors' => $e->errors()];
            }
        }

        return response()->json(['created' => $created, 'errors' => $errors]);
    }

    private function validateQuestion(Request $request): array
    {
        $validated = $request->validate([
            'topic_id' => ['nullable', 'integer', 'exists:topics,id'],
            'prompt' => ['required', 'string'],
            'explanation' => ['nullable', 'string'],
            'choices' => ['required', 'array', 'min:2', 'max:6'],
            'choices.*.text' => ['required', 'string', 'max:255'],
            'choices.*.is_correct' => ['required', 'boolean'],
        ]);

        if (collect($validated['choices'])->where('is_correct', true)->count() !== 1) {
            throw ValidationException::withMessages(['choices' => ['Exactly one choice must be marked correct.']]);
        }

        return $validated;
    }
}
