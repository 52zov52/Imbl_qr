<?php

namespace App\Models;

use Database\Factories\PageTemplateFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PageTemplate extends Model
{
    /** @use HasFactory<PageTemplateFactory> */
    use HasFactory;

    protected $fillable = [
        'slug', 'name', 'description', 'category', 'document', 'preview_path',
        'is_system', 'is_active', 'created_by', 'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'document' => 'array',
            'is_system' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    /** @return HasMany<Page> */
    public function pages(): HasMany
    {
        return $this->hasMany(Page::class, 'template_id');
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
