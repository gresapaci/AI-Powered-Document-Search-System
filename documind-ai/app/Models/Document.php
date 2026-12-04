<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Document extends Model
{
    protected $fillable = [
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
    ];

    protected $hidden = [
        'file_path',
        'extracted_text',
        'extracted_pages',
        'error_message',
    ];

    protected function casts(): array
    {
        return [
            'document_date' => 'date:Y-m-d',
            'processed_at' => 'datetime',
            'extracted_pages' => 'array',
            'file_size' => 'integer',
            'page_count' => 'integer',
            'word_count' => 'integer',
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
}
