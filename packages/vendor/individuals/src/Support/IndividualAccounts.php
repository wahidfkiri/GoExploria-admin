<?php

namespace Vendor\Individuals\Support;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Vendor\Individuals\Mail\VerifyIndividualEmail;
use Vendor\Individuals\Models\ContactMessage;
use Vendor\Individuals\Models\IndividualMedia;
use Vendor\Individuals\Models\IndividualPost;
use Vendor\Individuals\Models\IndividualProfile;
use Vendor\Individuals\Models\MediaCollection;

/**
 * Création, parcours d'inscription et suppression des comptes particuliers.
 * Point unique : contrôleurs manuel et Google passent tous deux par ici.
 */
class IndividualAccounts
{
    public const ROLE = 'individual';

    // Étapes du parcours (l'ordre fait foi).
    public const STEP_ACCOUNT = 1;
    public const STEP_PERSONAL = 2;
    public const STEP_TYPE = 3;
    public const STEP_DISCOVERY = 4;
    public const STEP_TERMS = 5;
    public const STEP_VERIFY = 6;
    public const STEP_WELCOME = 7;

    public const STEPS = [
        1 => 'Compte',
        2 => 'Profil',
        3 => 'Type de compte',
        4 => 'Découverte',
        5 => 'Conditions',
        6 => 'Vérification',
        7 => 'Bienvenue',
    ];

    private const RESERVED_USERNAMES = ['admin', 'app', 'api', 'discover', 'register', 'login', 'logout', 'settings', 'support', 'goexploria', 'individuals', 'search', 'blog', 'contact', 'sitemap'];

    public static function isIndividual(?User $user): bool
    {
        return $user !== null && $user->hasRole(self::ROLE);
    }

    public static function profileOf(User $user): ?IndividualProfile
    {
        return IndividualProfile::where('user_id', $user->id)->first();
    }

    public static function createManual(array $data, array $utm = []): User
    {
        return DB::transaction(function () use ($data, $utm) {
            $user = new User();
            $user->forceFill([
                'name' => trim($data['first_name'] . ' ' . $data['last_name']),
                'email' => mb_strtolower(trim($data['email'])),
                'password' => Hash::make($data['password']),
                'is_active' => true,
            ])->save();

            self::attachRole($user);
            self::createProfile($user, $data['first_name'], $data['last_name'], $utm, true);

            return $user;
        });
    }

    /**
     * @param array{id:string,email:string,name:?string,first_name:?string,last_name:?string,avatar:?string,verified:bool} $google
     */
    public static function createFromGoogle(array $google, array $utm = []): User
    {
        return DB::transaction(function () use ($google, $utm) {
            [$first, $last] = self::splitName($google);

            $user = new User();
            $user->forceFill([
                'name' => trim($first . ' ' . $last) ?: Str::before($google['email'], '@'),
                'email' => mb_strtolower($google['email']),
                // Mot de passe aléatoire inconnu : le compte ne s'ouvre que par Google
                // tant que l'utilisateur n'a pas choisi de mot de passe (Paramètres).
                'password' => Hash::make(Str::random(64)),
                'google_id' => $google['id'],
                'avatar' => $google['avatar'] && str_starts_with($google['avatar'], 'https://') ? $google['avatar'] : null,
                'email_verified_at' => $google['verified'] ? now() : null,
                'is_active' => true,
            ])->save();

            self::attachRole($user);
            self::createProfile($user, $first ?: $user->name, $last, $utm, false);

            return $user;
        });
    }

    public static function attachRole(User $user): void
    {
        Role::findOrCreate(self::ROLE, 'web');
        $user->assignRole(self::ROLE);
    }

    private static function createProfile(User $user, string $first, string $last, array $utm, bool $hasPassword): IndividualProfile
    {
        $profile = new IndividualProfile();
        $profile->user_id = $user->id;
        $profile->first_name = Str::limit(trim($first), 80, '');
        $profile->last_name = Str::limit(trim($last), 80, '');
        $profile->username = self::uniqueUsername($first, $last);
        $profile->visibility = IndividualProfile::VISIBILITY_PUBLIC;
        $profile->moderation_status = 'active';
        $profile->utm = $utm ?: null;
        $profile->has_password = $hasPassword;
        $profile->onboarding_step = self::STEP_PERSONAL;
        $profile->notification_preferences = config('individuals.notification_defaults');
        $profile->save();

        return $profile;
    }

    public static function uniqueUsername(string $first, string $last, ?int $ignoreProfileId = null): string
    {
        $base = Str::slug(trim($first . ' ' . $last)) ?: 'explorateur';
        $base = Str::limit($base, 32, '');
        if (in_array($base, self::RESERVED_USERNAMES, true) || mb_strlen($base) < 3) {
            $base = 'explorateur-' . $base;
        }

        $username = $base;
        $i = 2;
        while (IndividualProfile::where('username', $username)
            ->when($ignoreProfileId, fn ($q) => $q->where('id', '!=', $ignoreProfileId))->exists()) {
            $username = $base . '-' . $i++;
        }

        return $username;
    }

    public static function isReservedUsername(string $username): bool
    {
        return in_array(strtolower($username), self::RESERVED_USERNAMES, true);
    }

    private static function splitName(array $google): array
    {
        $first = trim((string) ($google['first_name'] ?? ''));
        $last = trim((string) ($google['last_name'] ?? ''));
        if ($first === '' && filled($google['name'] ?? null)) {
            $parts = preg_split('/\s+/', trim($google['name']), 2);
            $first = $parts[0];
            $last = $parts[1] ?? '';
        }

        return [$first, $last];
    }

    /** Avance l'étape mémorisée sans jamais reculer. */
    public static function reach(IndividualProfile $profile, int $step): void
    {
        if ($profile->onboarding_step < $step) {
            $profile->onboarding_step = $step;
            $profile->save();
        }
    }

    /**
     * Termine l'inscription si tout est réuni : étapes 1 à 5 faites ET e-mail vérifié.
     */
    public static function completeIfReady(IndividualProfile $profile): bool
    {
        $user = $profile->user;
        if ($profile->onboarding_completed_at) {
            return true;
        }
        if (! $profile->terms_accepted_at || ! $user || ! $user->email_verified_at) {
            return false;
        }

        $profile->onboarding_completed_at = now();
        $profile->onboarding_step = self::STEP_WELCOME;
        $profile->save();

        return true;
    }

    public static function verificationUrl(User $user): string
    {
        return URL::temporarySignedRoute(
            'individuals.verify',
            now()->addMinutes(config('individuals.verification_expire', 60)),
            ['id' => $user->id, 'hash' => sha1($user->email)]
        );
    }

    public static function sendVerification(User $user): bool
    {
        try {
            Mail::to($user->email)->send(new VerifyIndividualEmail($user, self::verificationUrl($user)));

            return true;
        } catch (\Throwable $e) {
            Log::error('individuals: envoi du lien de vérification impossible', ['user' => $user->id, 'error' => $e->getMessage()]);

            return false;
        }
    }

    /**
     * Suppression définitive du compte et de tout son contenu (droit à l'effacement).
     */
    public static function deleteAccount(User $user): void
    {
        $uid = $user->id;

        IndividualPost::withTrashed()->ownedBy($uid)->forceDelete();
        IndividualMedia::withTrashed()->ownedBy($uid)->forceDelete();
        MediaCollection::ownedBy($uid)->delete();
        MediaStorage::deleteUserFolder($uid);

        DB::transaction(function () use ($user, $uid) {
            ContactMessage::where('recipient_user_id', $uid)->delete();
            DB::table('individual_view_stats')->where('owner_user_id', $uid)->delete();
            IndividualProfile::where('user_id', $uid)->delete();
            $user->roles()->detach();
            if (method_exists($user, 'permissions')) {
                $user->permissions()->detach();
            }
            if (\Illuminate\Support\Facades\Schema::hasTable('sessions')) {
                DB::table('sessions')->where('user_id', $uid)->delete();
            }
            $user->delete();
        });
    }
}
