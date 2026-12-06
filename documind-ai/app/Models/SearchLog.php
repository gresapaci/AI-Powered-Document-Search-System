<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SearchLog extends Model
{
    protected $fillable = [
        'ttft_ms',
        'organization_id',
        'user_id',
        'query',
        'model',
        'sources_count',
        'retrieval_ms',
        'generation_ms',
        'total_ms',
        'input_tokens',
        'output_tokens',
    ];

    public function organization()
    {
        return $this->belongsTo(Organization::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
