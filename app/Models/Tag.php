<?php

namespace App\Models;

use Database\Factories\TagFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Tag extends Model
{
    /** @use HasFactory<TagFactory> */
    use HasFactory;

    protected $fillable = ['slug', 'name'];

    /** @return BelongsToMany<Page> */
    public function pages(): BelongsToMany
    {
        return $this->belongsToMany(Page::class);
    }
}
