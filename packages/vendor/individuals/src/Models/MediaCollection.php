<?php

namespace Vendor\Individuals\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/** Album de photos/vidéos d'un particulier (connexion `cms`, à côté de cms_media). */
class MediaCollection extends Model
{
    protected $connection = 'cms';
    protected $table = 'cms_media_collections';

    protected $fillable = ['name', 'description', 'visibility'];

    public function media()
    {
        return $this->hasMany(IndividualMedia::class, 'collection_id');
    }

    public function scopeOwnedBy(Builder $q, int $userId): Builder
    {
        return $q->where('user_id', $userId);
    }

    public static function uniqueSlugFor(int $userId, string $name, ?int $ignoreId = null): string
    {
        $base = Str::limit(Str::slug($name) ?: 'album', 120, '');
        $slug = $base;
        $i = 2;
        while (static::where('user_id', $userId)->where('slug', $slug)
            ->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))->exists()) {
            $slug = $base . '-' . $i++;
        }

        return $slug;
    }
}
