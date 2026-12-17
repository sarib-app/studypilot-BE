<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'user_id', 'subject_id', 'topic_id', 'type', 'title',
    'file_path', 'original_filename', 'size_bytes', 'body', 'extracted_text',
])]
// The real disk path is never useful to a client — every read goes through download(), which
// resolves it server-side — and leaking it is one less thing to reason about if access rules
// ever get stricter than "any authenticated user with the id."
#[Hidden(['file_path'])]
class Document extends Model
{
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class);
    }

    public function topic(): BelongsTo
    {
        return $this->belongsTo(Topic::class);
    }

    public function highlights(): HasMany
    {
        return $this->hasMany(DocumentHighlight::class);
    }

    /** The readable text of this document, whatever its type — null if a PDF's text was never
     * successfully extracted. */
    public function textForAi(): ?string
    {
        return $this->type === 'typed_note' ? $this->body : $this->extracted_text;
    }
}
