<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Document;
use Illuminate\Http\JsonResponse;

class DocumentController extends Controller
{
    /** Read-only records for the admin dashboard — per spec, admin sees "basic uploaded-content
     * records" alongside user/subscription management, not a file management tool. */
    public function index(): JsonResponse
    {
        $documents = Document::with(['user:id,name,email', 'subject:id,name'])
            ->latest()
            ->paginate(50, ['id', 'user_id', 'subject_id', 'type', 'title', 'size_bytes', 'created_at']);

        return response()->json($documents);
    }
}
