<?php

namespace Vendor\Individuals\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Vendor\Individuals\Support\VideoEmbed;

/**
 * Photo ou vidéo d'un particulier.
 *
 * Réutilise cms_media (connexion `cms`) : etablissement_id NULL, user_id =
 * propriétaire, type = image | video, status = draft | published,
 * is_public = visibilité. Une vidéo externe (YouTube/Vimeo) n'a pas de
 * fichier : video_url porte le lien, path reste vide.
 */
class IndividualMedia extends Model
{
    use SoftDeletes;

    protected $connection = 'cms';
    protected $table = 'cms_media';

    protected $fillable = ['title', 'description', 'alt', 'is_public', 'status', 'collection_id'];

    protected $casts = [
        'is_public' => 'boolean',
        'metadata' => 'array',
        'size' => 'integer',
        'width' => 'integer',
        'height' => 'integer',
        'views_count' => 'integer',
    ];

    protected static function booted(): void
    {
        static::addGlobalScope('individuals', fn (Builder $q) => $q->whereNull('etablissement_id')->whereNotNull('user_id'));
    }

    public function collection()
    {
        return $this->belongsTo(MediaCollection::class, 'collection_id');
    }

    public function scopeOwnedBy(Builder $q, int $userId): Builder
    {
        return $q->where('user_id', $userId);
    }

    public function scopeImages(Builder $q): Builder
    {
        return $q->where('type', 'image');
    }

    public function scopeVideos(Builder $q): Builder
    {
        return $q->where('type', 'video');
    }

    /** Visible du public : publié, public, et hors album privé. */
    public function scopeVisibleToPublic(Builder $q): Builder
    {
        return $q->where('status', 'published')
            ->where('is_public', true)
            ->where(function ($w) {
                $w->whereNull('collection_id')
                    ->orWhereIn('collection_id', MediaCollection::query()->select('id')->where('visibility', 'public'));
            });
    }

    public function isVisibleToPublic(): bool
    {
        return $this->status === 'published' && $this->is_public
            && (! $this->collection_id || optional($this->collection)->visibility === 'public');
    }

    public function isExternalVideo(): bool
    {
        return $this->type === 'video' && blank($this->path) && filled($this->video_url);
    }

    public function getFileUrlAttribute(): ?string
    {
        return filled($this->path) ? IndividualProfile::fileUrl($this->path) : null;
    }

    public function getEmbedUrlAttribute(): ?string
    {
        return $this->isExternalVideo() ? VideoEmbed::embedUrl($this->video_url) : null;
    }

    public function getThumbnailUrlAttribute(): ?string
    {
        $vignette = $this->metadata['thumbnail'] ?? null;
        if ($vignette) {
            return IndividualProfile::fileUrl($vignette);
        }
        if ($this->type === 'image') {
            return $this->file_url;
        }

        return $this->isExternalVideo() ? VideoEmbed::thumbnail($this->video_url) : null;
    }

    public function getDisplayTitleAttribute(): string
    {
        return $this->title ?: ($this->type === 'video' ? 'Vidéo' : 'Photo');
    }
}
