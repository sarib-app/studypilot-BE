<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['topic_id', 'type', 'title', 'body', 'position', 'file_path', 'original_filename', 'size_bytes'])]
#[Hidden(['file_path'])]
class LearningContent extends Model
{
    protected $table = 'learning_content';

    public function topic(): BelongsTo
    {
        return $this->belongsTo(Topic::class);
    }
}
