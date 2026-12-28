<?php

namespace App\Support;

use App\Models\Etablissement;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Vendor\Individuals\Support\IndividualAccounts;

/**
 * Passage de session entre le site public et l'administration, pour les
 * comptes entreprise seulement.
 *
 * Les deux applications partagent la base, pas la session : l'une dépose un
 * jeton à usage unique (60 s), l'autre le consomme et ouvre — ou ferme — la
 * session du compte. La même classe existe dans l'autre projet : la table et
 * les adresses doivent rester identiques des deux côtés.
 */
class PassageEntreprise
{
    public const ENTREE = 'entree';
    public const SORTIE = 'sortie';

    /** Session ouverte aussi dans l'administration : la déconnexion ferme les deux. */
    public const SESSION = 'passage_entreprise';

    private const DUREE = 60;

    /** Où envoyer un compte qui vient de se connecter sur le site. */
    public static function atterrissage(User $user): string
    {
        return match (true) {
            // Renvoyé à son étape d'inscription si elle n'est pas terminée.
            IndividualAccounts::isIndividual($user) => route('app.home'),
            self::concerne($user) => route('espace-entreprise'),
            default => route('dashboard'),
        };
    }

    /**
     * Compte entreprise : inscrit comme tel, propriétaire d'un établissement ou
     * membre de son équipe. Jamais un administrateur : sa session ne s'ouvre
     * que par la page de connexion de l'administration.
     */
    public static function concerne(?User $user): bool
    {
        if (! $user || ! $user->is_active || ! self::disponible()) {
            return false;
        }
        foreach (['admin', 'super-admin', 'super_admin', IndividualAccounts::ROLE] as $role) {
            if ($user->hasRole($role)) {
                return false;
            }
        }

        return $user->hasRole(IndividualAccounts::ROLE_BUSINESS)
            || Etablissement::where('user_id', $user->getKey())->exists()
            || (Schema::hasTable('etablissement_user')
                && DB::table('etablissement_user')->where('user_id', $user->getKey())->exists());
    }

    /** Le site est déployé à part : la migration de l'administration peut manquer. */
    public static function disponible(): bool
    {
        return Schema::hasTable('passages_entreprise');
    }

    public static function urlDEntree(User $user): string
    {
        return self::admin('/acces-entreprise/' . self::deposer($user, self::ENTREE));
    }

    /** Adresse de l'administration qui y ferme aussi la session. */
    public static function urlDeSortie(User $user): string
    {
        return self::admin('/acces-entreprise/sortie/' . self::deposer($user, self::SORTIE));
    }

    private static function admin(string $chemin): string
    {
        return rtrim((string) config('ads.admin_url'), '/') . $chemin;
    }

    public static function deposer(User $user, string $sens): string
    {
        DB::table('passages_entreprise')->where('expire_a', '<', time())->delete();

        $jeton = Str::random(64);
        DB::table('passages_entreprise')->insert([
            'user_id' => $user->getKey(),
            'sens' => $sens,
            'empreinte' => hash('sha256', $jeton),
            'expire_a' => time() + self::DUREE,
        ]);

        return $jeton;
    }

    /** Compte désigné par le jeton, ou null. Un jeton ne sert qu'une fois. */
    public static function consommer(string $jeton, string $sens): ?User
    {
        $passage = DB::table('passages_entreprise')
            ->where('empreinte', hash('sha256', $jeton))
            ->where('sens', $sens)
            ->where('expire_a', '>=', time())
            ->first();

        // La suppression départage deux requêtes simultanées : une seule obtient 1.
        if (! $passage || DB::table('passages_entreprise')->where('id', $passage->id)->delete() !== 1) {
            return null;
        }

        return User::find($passage->user_id);
    }
}
