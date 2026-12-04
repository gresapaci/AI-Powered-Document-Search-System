<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DocumentChunk extends Model
{
    protected $fillable = [
        'organization_id',
        'document_id',
        'chunk_index',
        'page_number',
        'content',
        'word_count',
        'content_hash',
        'embedding_model',
        'embedding',
    ];

    protected $hidden = [
        'embedding',
    ];

    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class);
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }
}
