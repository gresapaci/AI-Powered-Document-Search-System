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
    ];

    protected function casts(): array
    {

        return [
            'chunk_count' => 'integer',
            'embedding_tokens' => 'integer',
            'embedded_at' => 'datetime',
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
