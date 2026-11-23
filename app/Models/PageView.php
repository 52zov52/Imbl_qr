<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PageView extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'page_id', 'qr_code_id', 'visitor_hash', 'session_hash', 'country', 'region',
        'user_agent_hash', 'referrer_host', 'is_bot', 'is_qr', 'created_at',
    ];

    protected function casts(): array
    {
        return [
            'is_bot' => 'boolean',
            'is_qr' => 'boolean',
            'created_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Page, $this> */
    public function page(): BelongsTo
    {
        return $this->belongsTo(Page::class);
    }
}
