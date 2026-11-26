<?php

namespace App\Models;

use App\Support\WebHtml;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** One piece of website content. The type decides where it shows on the public site. */
class WebEntry extends Model
{
    use SoftDeletes;

    /** type => [label, plural, public route prefix (null = no page of its own), icon] */
    public const TYPES = [
        'studio'      => ['Design studio service', 'Interior design studio', 'interior-design-studio', 'fa-compass-drafting'],
        'idea'        => ['Living space idea', 'Living space ideas', 'living-space-ideas', 'fa-couch'],
        'project'     => ['Portfolio project', 'Portfolio', 'portfolio', 'fa-images'],
        'catalogue'   => ['Catalogue', 'Catalogues', 'catalogues', 'fa-book-open'],
        'product'     => ['Furniture collection', 'Furniture', 'furniture', 'fa-chair'],
        'post'        => ['Blog post', 'Blog', 'blog', 'fa-newspaper'],
        'testimonial' => ['Testimonial', 'Testimonials', null, 'fa-quote-left'],
        'team'        => ['Team member', 'Team', null, 'fa-user-tie'],
    ];

    protected $fillable = ['type', 'title', 'slug', 'category', 'excerpt', 'body', 'cover', 'gallery', 'file', 'meta',
        'is_published', 'is_featured', 'sort', 'published_at', 'wp_id'];

    protected $casts = ['gallery' => 'array', 'meta' => 'array', 'is_published' => 'boolean', 'is_featured' => 'boolean', 'published_at' => 'datetime'];

    protected static function booted()
    {
        static::saving(function (WebEntry $e) {
            $e->body = WebHtml::clean($e->body);
            $e->excerpt = $e->excerpt !== null ? trim(strip_tags($e->excerpt)) ?: null : null;
            $e->slug = $e->uniqueSlug($e->slug ?: $e->title);
            if ($e->is_published && ! $e->published_at) {
                $e->published_at = now();
            }
        });
    }

    public function scopeLive($q, ?string $type = null)
    {
        $q->where('is_published', true)->where(fn ($w) => $w->whereNull('published_at')->orWhere('published_at', '<=', now()));

        return $type ? $q->where('type', $type) : $q;
    }

    public function scopeOrdered($q)
    {
        return $q->orderByDesc('is_featured')->orderBy('sort')->orderByDesc('published_at')->orderByDesc('id');
    }

    public function uniqueSlug(string $from): string
    {
        $base = Str::slug($from) ?: 'item';
        $slug = $base;
        for ($i = 2; static::withTrashed()->where('type', $this->type)->where('slug', $slug)->where('id', '!=', $this->id ?? 0)->exists(); $i++) {
            $slug = "{$base}-{$i}";
        }

        return $slug;
    }

    public function label(): string { return self::TYPES[$this->type][0] ?? ucfirst($this->type); }

    public function url(): ?string
    {
        $prefix = self::TYPES[$this->type][2] ?? null;

        return $prefix ? url($prefix . '/' . $this->slug) : null;
    }

    public static function media(?string $path): ?string
    {
        // asset() follows the address the site is actually served from (root or a sub-folder), unlike APP_URL
        return $path ? asset('storage/' . str_replace('%2F', '/', rawurlencode($path))) : null;
    }

    public function coverUrl(): ?string
    {
        return self::media($this->cover ?: ($this->gallery[0] ?? null));
    }

    public function galleryUrls(): array
    {
        return array_values(array_filter(array_map([self::class, 'media'], $this->gallery ?? [])));
    }

    public function summary(int $limit = 150): string
    {
        return $this->excerpt ?: WebHtml::text($this->body, $limit);
    }

    public function meta(string $key, $default = null) { return data_get($this->meta, $key, $default); }
}
