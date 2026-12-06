<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class ResourceArticle extends Model
{
    protected $fillable = [
        'title',
        'slug',
        'cover_image',
        'category',
        'tags',
        'is_free',
        'price',
        'price_currency',
        'price_label',
        'content',
        'meta_title',
        'meta_description',
        'keywords',
        'status',
        'published_at',
        'primary_site_service_id',
        'faq_json',
        'show_cta_button',
        'cta_button_text',
        'views_count',
    ];

    protected $casts = [
        'published_at'    => 'datetime',
        'faq_json'        => 'array',
        'show_cta_button' => 'boolean',
        'is_free'         => 'boolean',
        'price'           => 'decimal:2',
        'views_count'     => 'integer',
    ];

    /** Full URL for the cover image, or null if none. */
    public function getCoverImageUrlAttribute(): ?string
    {
        if (! $this->cover_image) {
            return null;
        }

        return Storage::disk('public')->url($this->cover_image);
    }

    /** Formatted price string. */
    public function getFormattedPriceAttribute(): ?string
    {
        if ($this->is_free) {
            return 'مجاني';
        }
        if ($this->price === null) {
            return null;
        }
        $currency = $this->price_currency ?: 'EGP';

        return number_format((float) $this->price, 0) . ' ' . $currency;
    }

    /** Available article categories. */
    public static function categories(): array
    {
        return [
            'محاسبة'          => 'محاسبة',
            'ضرائب'           => 'ضرائب',
            'قوائم مالية'     => 'قوائم مالية',
            'رواتب'           => 'رواتب',
            'مراجعة'          => 'مراجعة',
            'استثمار'         => 'استثمار',
            'نصائح مالية'    => 'نصائح مالية',
            'قانون الشركات'  => 'قانون الشركات',
            'أخرى'            => 'أخرى',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (ResourceArticle $model) {
            $model->slug = static::ensureUniqueSlug($model->slug, $model->title, null);
        });

        static::updating(function (ResourceArticle $model) {
            if ($model->isDirty('slug') || ($model->isDirty('title') && $model->slug === '')) {
                $model->slug = static::ensureUniqueSlug($model->slug, $model->title, $model->getKey());
            }
        });
    }

    public function primarySiteService(): BelongsTo
    {
        return $this->belongsTo(SiteService::class, 'primary_site_service_id');
    }

    public function leads(): HasMany
    {
        return $this->hasMany(ArticleLead::class);
    }

    /** Increment the views counter safely. */
    public function incrementViews(): void
    {
        $this->increment('views_count');
    }

    public function scopePublished($query)
    {
        return $query->where('status', 'published')
            ->whereNotNull('published_at')
            ->where('published_at', '<=', now());
    }

    public function scopeOrdered($query)
    {
        return $query->orderByDesc('published_at')->orderByDesc('id');
    }

    public function isPublished(): bool
    {
        return $this->status === 'published'
            && $this->published_at !== null
            && $this->published_at->lte(now());
    }

    public static function ensureUniqueSlug(?string $slug, ?string $title, ?int $exceptId): string
    {
        $base = trim((string) $slug);
        if ($base === '' && $title) {
            $base = Str::slug($title);
        }
        if ($base === '') {
            $base = 'article';
        }
        $base = Str::limit($base, 100, '');
        $candidate = $base;
        $n = 2;
        while (static::query()
            ->where('slug', $candidate)
            ->when($exceptId, fn ($q) => $q->where('id', '!=', $exceptId))
            ->exists()) {
            $candidate = Str::limit($base.'-'.$n, 160, '');
            $n++;
        }

        return $candidate;
    }
}
