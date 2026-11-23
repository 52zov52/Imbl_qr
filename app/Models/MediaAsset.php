<?php

namespace App\Models;

use App\MediaKind;
use App\MediaStatus;
use Database\Factories\MediaAssetFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Storage;

class MediaAsset extends Model
{
    /** @use HasFactory<MediaAssetFactory> */
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'uuid', 'original_name', 'path', 'disk', 'mime_type', 'kind', 'size_bytes',
        'width', 'height', 'duration_seconds', 'status', 'variants', 'metadata', 'uploaded_by',
    ];

    protected function casts(): array
    {
        return [
            'kind' => MediaKind::class,
            'status' => MediaStatus::class,
            'variants' => 'array',
            'metadata' => 'array',
            'size_bytes' => 'integer',
            'width' => 'integer',
            'height' => 'integer',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    /** @return HasMany<PageMediaRelation> */
    public function pageRelations(): HasMany
    {
        return $this->hasMany(PageMediaRelation::class);
    }

    public function publicUrl(): string
    {
        return Storage::disk($this->disk)->url($this->path);
    }

    public function variantUrl(string $variant): ?string
    {
        $path = $this->variants[$variant] ?? null;

        return is_string($path) ? Storage::disk($this->disk)->url($path) : null;
    }
}
