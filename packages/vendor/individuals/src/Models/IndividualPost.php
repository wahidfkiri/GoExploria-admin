<?php

namespace Vendor\Individuals\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

/**
 * Article de blog d'un particulier.
 *
 * Réutilise la table cms_blog_posts (connexion `cms`) : un article de
 * particulier n'a pas d'établissement (etablissement_id NULL) et appartient à
 * user_id. Le scope global garantit qu'on ne lit ni n'écrit jamais un article
 * d'établissement par ce modèle.
 */
class IndividualPost extends Model
{
    use SoftDeletes;

    protected $connection = 'cms';
    protected $table = 'cms_blog_posts';

    protected $fillable = [
        'title', 'excerpt', 'content', 'featured_image', 'tags', 'category',
        'status', 'published_at', 'seo_title', 'seo_description', 'allow_comments',
    ];

    protected $casts = [
        'tags' => 'array',
        'published_at' => 'datetime',
        'allow_comments' => 'boolean',
        'is_featured' => 'boolean',
        'views_count' => 'integer',
    ];

    protected static function booted(): void
    {
        static::addGlobalScope('individuals', fn (Builder $q) => $q->whereNull('etablissement_id'));

        static::creating(function (IndividualPost $post) {
            $post->etablissement_id = null;
        });
    }

    // Pas de relation Eloquent vers users : elle serait résolue sur la
    // connexion `cms` (autre base). Le profil se charge par
    // IndividualProfile::where('user_id', $post->user_id).

    public function scopeOwnedBy(Builder $q, int $userId): Builder
    {
        return $q->where('user_id', $userId);
    }

    /** Publié et dont la date de publication est atteinte. */
    public function scopePublished(Builder $q): Builder
    {
        return $q->where('status', 'published')
            ->whereNotNull('published_at')
            ->where('published_at', '<=', now());
    }

    public function isPublished(): bool
    {
        return $this->status === 'published' && $this->published_at && $this->published_at->lte(now());
    }

    public function getFeaturedImageUrlAttribute(): ?string
    {
        return $this->featured_image ? IndividualProfile::fileUrl($this->featured_image) : null;
    }

    public function getReadingTimeAttribute(): int
    {
        return max(1, (int) ceil(str_word_count(strip_tags((string) $this->content)) / 200));
    }

    public function getCategoryLabelAttribute(): ?string
    {
        return $this->category ? (config('individuals.categories')[$this->category] ?? null) : null;
    }

    public function getSummaryAttribute(): string
    {
        $texte = $this->excerpt ?: strip_tags((string) $this->content);

        return Str::limit(trim(preg_replace('/\s+/', ' ', html_entity_decode($texte))), 180);
    }

    public static function uniqueSlugFor(int $userId, string $title, ?int $ignoreId = null): string
    {
        $base = Str::slug($title) ?: 'article';
        $base = Str::limit($base, 150, '');
        $slug = $base;
        $i = 2;

        while (static::withTrashed()->where('user_id', $userId)->where('slug', $slug)
            ->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))->exists()) {
            $slug = $base . '-' . $i++;
        }

        return $slug;
    }
}
