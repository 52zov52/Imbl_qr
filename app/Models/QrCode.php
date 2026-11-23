<?php

namespace App\Models;

use Database\Factories\QrCodeFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class QrCode extends Model
{
    /** @use HasFactory<QrCodeFactory> */
    use HasFactory;

    protected $fillable = [
        'page_id', 'token', 'target_url', 'foreground', 'background',
        'logo_asset_id', 'size', 'margin', 'corner_style', 'caption',
        'error_correction', 'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'size' => 'integer',
            'margin' => 'integer',
            'error_correction' => 'integer',
        ];
    }

    /** @return BelongsTo<Page, $this> */
    public function page(): BelongsTo
    {
        return $this->belongsTo(Page::class);
    }

    /** @return HasMany<QrScan> */
    public function scans(): HasMany
    {
        return $this->hasMany(QrScan::class);
    }
}
