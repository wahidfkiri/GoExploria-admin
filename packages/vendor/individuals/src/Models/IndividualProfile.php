<?php

namespace Vendor\Individuals\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

/**
 * Profil d'un compte particulier (1–1 avec users).
 */
class IndividualProfile extends Model
{
    protected $table = 'individual_profiles';

    // Ce que l'utilisateur peut écrire via les formulaires ; la modération,
    // les compteurs et les dates d'acceptation sont posés explicitement.
    protected $fillable = [
        'first_name', 'last_name', 'country_id', 'country_name', 'city', 'headline',
        'bio', 'website', 'social_links', 'visibility', 'allow_contact',
        'discovery_source', 'discovery_other', 'notification_preferences',
    ];

    protected $casts = [
        'social_links' => 'array',
        'entreprise' => 'array',
        'utm' => 'array',
        'notification_preferences' => 'array',
        'allow_contact' => 'boolean',
        'has_password' => 'boolean',
        'terms_accepted_at' => 'datetime',
        'privacy_accepted_at' => 'datetime',
        'onboarding_completed_at' => 'datetime',
        'profile_views' => 'integer',
        'onboarding_step' => 'integer',
    ];

    public const VISIBILITY_PUBLIC = 'public';
    public const VISIBILITY_PRIVATE = 'private';

    /** Inscription « Entreprise » (étape 3), terminée ou non. */
    public function isBusiness(): bool
    {
        return $this->account_type === 'business';
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Profils visibles par le public : publics, non suspendus, inscription terminée, compte actif. */
    public function scopeDiscoverable(Builder $q): Builder
    {
        return $q->where('visibility', self::VISIBILITY_PUBLIC)
            ->where('moderation_status', 'active')
            ->whereNotNull('onboarding_completed_at')
            ->whereHas('user', fn ($u) => $u->where('is_active', true)->whereNotNull('email_verified_at'));
    }

    public function isDiscoverable(): bool
    {
        return $this->visibility === self::VISIBILITY_PUBLIC
            && $this->moderation_status === 'active'
            && $this->onboarding_completed_at !== null
            && $this->user
            && $this->user->is_active
            && $this->user->email_verified_at !== null;
    }

    public function getFullNameAttribute(): string
    {
        return trim($this->first_name . ' ' . $this->last_name);
    }

    public function getLocationAttribute(): string
    {
        return collect([$this->city, $this->country_name])->filter()->implode(', ');
    }

    public function getAvatarUrlAttribute(): ?string
    {
        if ($this->avatar_path) {
            return self::fileUrl($this->avatar_path);
        }
        $avatar = $this->user?->avatar;

        return $avatar && preg_match('#^https://#i', $avatar) ? $avatar : null;
    }

    public function getCoverUrlAttribute(): ?string
    {
        return $this->cover_path ? self::fileUrl($this->cover_path) : null;
    }

    public function getInitialsAttribute(): string
    {
        return mb_strtoupper(mb_substr($this->first_name, 0, 1) . mb_substr($this->last_name, 0, 1));
    }

    public function getPublicUrlAttribute(): string
    {
        return route('individuals.profile', $this->username);
    }

    public function notificationPref(string $key): bool
    {
        $prefs = array_merge(config('individuals.notification_defaults', []), $this->notification_preferences ?? []);

        return (bool) ($prefs[$key] ?? false);
    }

    public static function fileUrl(string $path): string
    {
        if (preg_match('#^https?://#i', $path)) {
            return $path;
        }

        return Storage::disk(config('individuals.disk', 'public'))->url($path);
    }
}
