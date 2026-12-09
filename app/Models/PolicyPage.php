<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PolicyPage extends Model
{
    public const ALLOWED_SLUGS = [
        'terms-and-conditions',
        'privacy-policy',
        'refund-and-cancellation-policy',
    ];

    protected $fillable = [
        'title',
        'slug',
        'short_description',
        'status',
        'publication_status',
        'seo_title',
        'seo_description',
        'seo_keywords',
        'canonical_url',
        'published_at',
    ];

    protected $casts = [
        'published_at' => 'datetime',
    ];

    public function sections(): HasMany
    {
        return $this->hasMany(PolicyPageSection::class)->orderBy('sort_order')->orderBy('id');
    }

    public function activeSections(): HasMany
    {
        return $this->hasMany(PolicyPageSection::class)
            ->where('status', 'active')
            ->orderBy('sort_order')
            ->orderBy('id');
    }

    public function isPubliclyVisible(): bool
    {
        return $this->status === 'active' && $this->publication_status === 'published';
    }
}
