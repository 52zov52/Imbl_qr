<?php

namespace App\Models;

use App\PageStatus;
use Database\Factories\PageFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\URL;

class Page extends Model
{
    /** @use HasFactory<PageFactory> */
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'public_id',
        'qr_token',
        'title',
        'slug',
        'description',
        'status',
        'editor_mode',
        'draft_document',
        'published_document',
        'current_version_id',
        'published_version_id',
        'template_id',
        'created_by',
        'updated_by',
        'last_editor_id',
        'published_by',
        'published_at',
        'archived_at',
        'is_demo',
        'indexable',
        'preview_asset_id',
    ];

    protected function casts(): array
    {
        return [
            'draft_document' => 'array',
            'published_document' => 'array',
            'status' => PageStatus::class,
            'published_at' => 'datetime',
            'archived_at' => 'datetime',
            'is_demo' => 'boolean',
            'indexable' => 'boolean',
        ];
    }

    public function statusEnum(): PageStatus
    {
        return $this->status ?? PageStatus::Draft;
    }

    public function publicPath(): string
    {
        return '/p/'.$this->public_id;
    }

    public function qrPath(): string
    {
        return '/q/'.$this->qr_token;
    }

    public function publicUrl(): string
    {
        return URL::to($this->publicPath());
    }

    public function qrUrl(): string
    {
        return URL::to($this->qrPath());
    }

    public function qrImageUrl(string $format = 'png'): string
    {
        return route('public.qr.image', ['publicId' => $this->public_id, 'format' => $format]);
    }

    /** @return HasMany<PageVersion> */
    public function versions(): HasMany
    {
        return $this->hasMany(PageVersion::class);
    }

    /** @return HasMany<PagePublication> */
    public function publications(): HasMany
    {
        return $this->hasMany(PagePublication::class);
    }

    /** @return HasOne<QrCode> */
    public function qrCode(): HasOne
    {
        return $this->hasOne(QrCode::class);
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return BelongsTo<User, $this> */
    public function lastEditor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'last_editor_id');
    }

    /** @return BelongsTo<PageTemplate, $this> */
    public function template(): BelongsTo
    {
        return $this->belongsTo(PageTemplate::class, 'template_id');
    }

    /** @return BelongsToMany<Category> */
    public function categories(): BelongsToMany
    {
        return $this->belongsToMany(Category::class);
    }

    /** @return BelongsToMany<Tag> */
    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(Tag::class);
    }

    /** @return HasMany<PageMediaRelation> */
    public function mediaRelations(): HasMany
    {
        return $this->hasMany(PageMediaRelation::class);
    }

    /** @return HasMany<PageView> */
    public function views(): HasMany
    {
        return $this->hasMany(PageView::class);
    }

    /** @return HasMany<QrScan> */
    public function scans(): HasMany
    {
        return $this->hasMany(QrScan::class);
    }

    /** @return HasMany<Comment> */
    public function comments(): HasMany
    {
        return $this->hasMany(Comment::class);
    }

    /** @return HasOne<EditingLock> */
    public function editingLock(): HasOne
    {
        return $this->hasOne(EditingLock::class);
    }

    public function scopePublished($query): void
    {
        $query->where('status', PageStatus::Published->value);
    }

    public function scopeCatalogVisible($query): void
    {
        $query->where('status', PageStatus::Published->value)
            ->where('is_demo', false);
    }
}
