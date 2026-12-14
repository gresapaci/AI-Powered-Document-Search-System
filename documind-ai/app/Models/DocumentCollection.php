<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DocumentCollection extends Model
{
    protected $fillable = ['organization_id', 'name', 'description'];

    public function organization()
    {
        return $this->belongsTo(Organization::class);
    }

    public function documents()
    {
        return $this->hasMany(Document::class, 'collection_id');
    }
}
