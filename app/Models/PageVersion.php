<?php

namespace App\Models;

use App\VersionKind;
use Database\Factories\PageVersionFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PageVersion extends Model
{
    /** @use HasFactory<PageVersionFactory> */
    use HasFactory;

    protected $fillable = ['page_id', 'number', 'kind', 'label', 'document', 'created_by'];

    protected function casts(): array
    {
        return [
            'document' => 'array',
            'kind' => VersionKind::class,
        ];
    }

    /** @return BelongsTo<Page, $this> */
    public function page(): BelongsTo
    {
        return $this->belongsTo(Page::class);
    }

    /** @return BelongsTo<User, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
