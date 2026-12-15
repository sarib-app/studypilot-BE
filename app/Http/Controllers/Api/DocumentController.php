<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Document;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Smalot\PdfParser\Parser as PdfParser;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class DocumentController extends Controller
{
    private const MAX_FILE_BYTES = 20 * 1024 * 1024; // 20MB per file, per spec (admin-configurable later).
    private const FREE_STORAGE_BYTES = 100 * 1024 * 1024; // Free-tier allowance; no premium tier built yet.

    public function index(Request $request): JsonResponse
    {
        $query = Document::where('user_id', $request->user()->id)->with(['subject', 'topic']);

        if ($request->filled('subject_id')) {
            $query->where('subject_id', $request->integer('subject_id'));
        }
        if ($request->filled('topic_id')) {
            $query->where('topic_id', $request->integer('topic_id'));
        }

        return response()->json($this->withDownloadUrls($query->latest()->get()));
    }

    /** Accepts either an uploaded PDF file or typed note text — never both — per the spec's
     * "File (PDF or typed notes)" single input. */
    public function store(Request $request): JsonResponse
    {
        $user = $request->user();

        $validated = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'subject_id' => ['required', 'integer', 'exists:subjects,id'],
            'topic_id' => ['nullable', 'integer', 'exists:topics,id'],
            'file' => ['nullable', 'file', 'mimes:pdf', 'max:' . (self::MAX_FILE_BYTES / 1024)],
            'body' => ['nullable', 'string'],
        ]);

        if (! $request->hasFile('file') && blank($validated['body'] ?? null)) {
            throw ValidationException::withMessages(['file' => ['Upload a PDF or type a note.']]);
        }
        if ($request->hasFile('file') && filled($validated['body'] ?? null)) {
            throw ValidationException::withMessages(['file' => ['Choose either a file upload or typed notes, not both.']]);
        }

        if ($request->hasFile('file')) {
            $file = $request->file('file');
            $usedBytes = Document::where('user_id', $user->id)->sum('size_bytes');
            if ($usedBytes + $file->getSize() > self::FREE_STORAGE_BYTES) {
                throw ValidationException::withMessages(['file' => ['This would go over your storage allowance.']]);
            }

            $path = $file->storeAs('documents/' . $user->id, Str::uuid() . '.pdf', 'local');

            $document = Document::create([
                'user_id' => $user->id,
                'subject_id' => $validated['subject_id'],
                'topic_id' => $validated['topic_id'] ?? null,
                'type' => 'pdf',
                'title' => $validated['title'],
                'file_path' => $path,
                'original_filename' => $file->getClientOriginalName(),
                'size_bytes' => $file->getSize(),
                'extracted_text' => $this->extractPdfText(Storage::disk('local')->path($path)),
            ]);
        } else {
            $document = Document::create([
                'user_id' => $user->id,
                'subject_id' => $validated['subject_id'],
                'topic_id' => $validated['topic_id'] ?? null,
                'type' => 'typed_note',
                'title' => $validated['title'],
                'body' => $validated['body'],
                'size_bytes' => strlen($validated['body']),
            ]);
        }

        return response()->json($this->withDownloadUrls([$document->load(['subject', 'topic'])])[0], 201);
    }

    /** Title is renamable either way; body only makes sense for a typed note — there's no
     * "edit" for a PDF's actual content, just reopening it (see publicDownload below). */
    public function update(Request $request, Document $document): JsonResponse
    {
        abort_if($document->user_id !== $request->user()->id, 404);

        $validated = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'body' => [$document->type === 'typed_note' ? 'required' : 'prohibited', 'string'],
        ]);

        $document->update([
            'title' => $validated['title'],
            ...($document->type === 'typed_note' ? ['body' => $validated['body'], 'size_bytes' => strlen($validated['body'])] : []),
        ]);

        return response()->json($this->withDownloadUrls([$document->load(['subject', 'topic'])])[0]);
    }

    public function download(Request $request, Document $document): StreamedResponse
    {
        abort_if($document->user_id !== $request->user()->id, 404);
        abort_if($document->type !== 'pdf' || ! $document->file_path, 404);

        return Storage::disk('local')->download($document->file_path, $document->original_filename ?? 'document.pdf');
    }

    /** Signature-gated, not auth-gated — see the route comment for why. */
    public function publicDownload(Document $document): StreamedResponse
    {
        abort_if($document->type !== 'pdf' || ! $document->file_path, 404);

        return Storage::disk('local')->download($document->file_path, $document->original_filename ?? 'document.pdf');
    }

    public function destroy(Request $request, Document $document): JsonResponse
    {
        abort_if($document->user_id !== $request->user()->id, 404);

        if ($document->file_path) {
            Storage::disk('local')->delete($document->file_path);
        }
        $document->delete();

        return response()->json(['message' => 'Document deleted.']);
    }

    /** Best-effort — a scanned/image-only or malformed PDF just ends up with no extracted text,
     * which only means Pilot can't read it yet; the upload itself still succeeds either way. */
    private function extractPdfText(string $absolutePath): ?string
    {
        try {
            $text = (new PdfParser())->parseFile($absolutePath)->getText();

            return trim($text) === '' ? null : $text;
        } catch (\Throwable $e) {
            Log::warning('PDF text extraction failed', ['path' => $absolutePath, 'error' => $e->getMessage()]);

            return null;
        }
    }

    /** @param iterable<int, Document> $documents */
    private function withDownloadUrls(iterable $documents): iterable
    {
        foreach ($documents as $document) {
            if ($document->type === 'pdf') {
                $document->download_url = URL::temporarySignedRoute(
                    'documents.public-download',
                    now()->addMinutes(10),
                    ['document' => $document->id],
                );
            }
        }

        return $documents;
    }
}
