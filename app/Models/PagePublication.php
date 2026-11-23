<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PagePublication extends Model
{
    protected $fillable = [
        'page_id', 'version_id', 'published_by', 'action', 'document_snapshot',
    ];

    protected function casts(): array
    {
        return [
            'document_snapshot' => 'array',
        ];
    }
}
