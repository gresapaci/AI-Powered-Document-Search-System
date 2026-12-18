<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Document extends Model
{
    protected $fillable = [
        'embedding_status',
        'chunk_count',
        'embedding_tokens',
        'embedding_model',
        'embedded_at',
        'embedding_error',
        'embedding_total',
        'embedding_processed',
        'embedding_run',
        'embedding_resume_at',
        'embedding_retries',
        'embedding_pause_reason',
        'chunking',
        'organization_id',
        'uploaded_by',
        'title',
        'original_name',
        'file_path',
        'mime_type',
        'file_size',
        'author',
        'document_date',
        'extracted_text',
        'extracted_pages',
        'page_count',
        'word_count',
        'status',
        'error_message',
        'processed_at',
        'collection_id',
        'tags',
    ];

    protected $hidden = [
        'embedding_error',
        'file_path',
        'extracted_text',
        'extracted_pages',
        'error_message',
        'embedding_run',
        'embedding_retries',
        'chunking',
    ];

    protected $appends = ['embedding_stalled'];

    /** Minutes without progress after which a user may resume indexing. */
    private const STALLED_AFTER_MINUTES = 30;

    /**
     * True when the job chain was probably lost (for example the worker was
     * killed repeatedly), so Reprocess and Delete must not stay blocked.
     */
    public function getEmbeddingStalledAttribute(): bool
    {
        if (($this->attributes['embedding_status'] ?? null) !== 'processing'
            || empty($this->attributes['updated_at'])) {
            return false;
        }

        $cutoff = now()->subMinutes(self::STALLED_AFTER_MINUTES);

        return $this->updated_at->lt($cutoff)
            && ($this->embedding_resume_at === null || $this->embedding_resume_at->lt($cutoff));
    }

    protected function casts(): array
    {

        return [
            'chunk_count' => 'integer',
            'embedding_tokens' => 'integer',
            'embedded_at' => 'datetime',
            'embedding_total' => 'integer',
            'embedding_processed' => 'integer',
            'embedding_retries' => 'integer',
            'chunking' => 'array',
            'embedding_resume_at' => 'datetime',
            'document_date' => 'date:Y-m-d',
            'processed_at' => 'datetime',
            'extracted_pages' => 'array',
            'file_size' => 'integer',
            'page_count' => 'integer',
            'word_count' => 'integer',
            'tags' => 'array',
        ];
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(
            User::class,
            'uploaded_by'
        );
    }

    public function chunks()
    {
        return $this->hasMany(DocumentChunk::class);
    }

    public function collection(): BelongsTo
    {
        return $this->belongsTo(DocumentCollection::class, 'collection_id');
    }
}
