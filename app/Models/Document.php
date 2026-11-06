<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'user_id', 'subject_id', 'topic_id', 'type', 'title',
    'file_path', 'original_filename', 'size_bytes', 'body',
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
}
