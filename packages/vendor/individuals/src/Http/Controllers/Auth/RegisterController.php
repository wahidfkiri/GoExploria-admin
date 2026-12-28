<?php

namespace Vendor\Individuals\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\Country;
use App\Support\PassageEntreprise;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Vendor\Individuals\Models\IndividualProfile;
use Vendor\Individuals\Support\IndividualAccounts as Accounts;
use Vendor\Individuals\Support\MediaStorage;

/**
 * Parcours d'inscription en 7 étapes.
 *
 * L'étape 1 crée le compte (ou Google le crée) ; les étapes suivantes sont
 * enregistrées une à une, et l'utilisateur peut revenir sur toute étape déjà
 * atteinte. Tant que l'inscription n'est pas terminée, /app reste fermé
 * (middleware individual.onboarded).
 */
class RegisterController extends Controller
{
    /** GET /register : formulaire de création, ou reprise du parcours. */
    public function start(Request $request)
    {
        $this->captureUtm($request);

        if ($user = $request->user()) {
            if (! Accounts::isIndividual($user)) {
                return redirect()->to(PassageEntreprise::atterrissage($user));
            }
            $profile = Accounts::profileOf($user);

            return $profile?->onboarding_completed_at
                ? redirect()->route('app.home')
                : redirect()->route('individuals.register.step', $profile?->onboarding_step ?? 2);
        }

        return view('individuals::register.account', [
            'step' => Accounts::STEP_ACCOUNT,
            'steps' => Accounts::STEPS,
            'reached' => 1,
            'profile' => null,
            'user' => null,
        ]);
    }

    /** POST /register : étape 1, création du compte manuel. */
    public function storeAccount(Request $request)
    {
        $data = $request->validate($this->accountRules(null), [], $this->attributes());

        $user = Accounts::createManual($data, $request->session()->get('individuals.utm', []));
        Auth::login($user);
        $request->session()->regenerate();

        return redirect()->route('individuals.register.step', Accounts::STEP_PERSONAL);
    }

    public function show(Request $request, int $step)
    {
        [$user, $profile] = $this->context($request);
        if ($redirect = $this->guardStep($profile, $step)) {
            return $redirect;
        }

        $data = [
            'step' => $step,
            'steps' => Accounts::STEPS,
            'reached' => $profile->onboarding_completed_at ? Accounts::STEP_WELCOME : $profile->onboarding_step,
            'profile' => $profile,
            'user' => $user,
        ];

        return match ($step) {
            Accounts::STEP_ACCOUNT => view('individuals::register.account', $data),
            Accounts::STEP_PERSONAL => view('individuals::register.personal', $data + [
                'countries' => $this->countries(),
                'networks' => config('individuals.social_networks'),
            ]),
            Accounts::STEP_TYPE => view('individuals::register.type', $data + ['types' => Accounts::accountTypes()]),
            Accounts::STEP_DISCOVERY => view('individuals::register.discovery', $data + ['sources' => config('individuals.discovery_sources')]),
            Accounts::STEP_TERMS => view('individuals::register.terms', $data),
            Accounts::STEP_VERIFY => view('individuals::register.verify', $data),
            Accounts::STEP_WELCOME => view('individuals::register.welcome', $data),
            default => abort(404),
        };
    }

    public function save(Request $request, int $step)
    {
        [$user, $profile] = $this->context($request);
        if ($redirect = $this->guardStep($profile, $step)) {
            return $redirect;
        }

        switch ($step) {
            case Accounts::STEP_ACCOUNT:
                $data = $request->validate($this->accountRules($user), [], $this->attributes());
                $profile->first_name = $data['first_name'];
                $profile->last_name = $data['last_name'];
                $user->name = trim($data['first_name'] . ' ' . $data['last_name']);
                $nouvelEmail = mb_strtolower(trim($data['email']));
                if ($nouvelEmail !== $user->email) {
                    if (filled($user->google_id)) {
                        return back()->withErrors(['email' => 'L\'adresse d\'un compte Google se modifie depuis Google.']);
                    }
                    $user->email = $nouvelEmail;
                    $user->email_verified_at = null;
                }
                if (filled($data['password'] ?? null)) {
                    $user->password = \Illuminate\Support\Facades\Hash::make($data['password']);
                    $profile->has_password = true;
                }
                $user->save();
                $profile->save();
                break;

            case Accounts::STEP_PERSONAL:
                $data = $request->validate($this->personalRules(), [], $this->attributes());
                $profile->fill([
                    'country_id' => $data['country_id'] ?? null,
                    'country_name' => $this->countryName($data['country_id'] ?? null),
                    'city' => $data['city'],
                    'bio' => $data['bio'] ?? null,
                    'website' => $data['website'] ?? null,
                    'social_links' => array_filter($data['social'] ?? []),
                ]);
                if ($request->hasFile('avatar')) {
                    MediaStorage::delete($profile->avatar_path);
                    $profile->avatar_path = MediaStorage::storeImage($request->file('avatar'), $user->id, 'profile', 800)['path'];
                }
                $profile->save();
                break;

            case Accounts::STEP_TYPE:
                $disponibles = array_keys(array_filter(Accounts::accountTypes(), fn ($t) => $t['available']));
                $data = $request->validate([
                    'account_type' => ['required', Rule::in($disponibles)],
                    'entreprise.nom' => ['exclude_unless:account_type,business', 'required', 'string', 'max:255'],
                    'entreprise.telephone' => ['exclude_unless:account_type,business', 'nullable', 'string', 'max:20'],
                    'entreprise.adresse' => ['exclude_unless:account_type,business', 'nullable', 'string', 'max:255'],
                    'entreprise.code_postal' => ['exclude_unless:account_type,business', 'nullable', 'string', 'max:10'],
                ], [
                    'account_type.in' => 'Ce type de compte n\'est pas encore disponible.',
                    'entreprise.nom.required' => 'Indiquez le nom de votre entreprise.',
                ], $this->attributes());
                // Le rôle `individual` reste jusqu'à la fin de l'inscription (Accounts::openBusiness).
                if ($data['account_type'] !== ($profile->account_type ?? 'individual') || isset($data['entreprise'])) {
                    $profile->account_type = $data['account_type'];
                    $profile->entreprise = $data['entreprise'] ?? null;
                    $profile->save();
                }
                break;

            case Accounts::STEP_DISCOVERY:
                $data = $request->validate([
                    'discovery_source' => ['required', Rule::in(array_keys(config('individuals.discovery_sources')))],
                    'discovery_other' => ['required_if:discovery_source,other', 'nullable', 'string', 'max:160'],
                ], [
                    'discovery_source.required' => 'Merci d\'indiquer comment vous avez connu Go Exploria.',
                    'discovery_other.required_if' => 'Précisez comment vous avez connu Go Exploria.',
                ]);
                $profile->discovery_source = $data['discovery_source'];
                $profile->discovery_other = $data['discovery_source'] === 'other' ? $data['discovery_other'] : null;
                if (empty($profile->utm) && $request->session()->has('individuals.utm')) {
                    $profile->utm = $request->session()->get('individuals.utm');
                }
                $profile->save();
                break;

            case Accounts::STEP_TERMS:
                $request->validate([
                    'accept_terms' => ['accepted'],
                    'accept_privacy' => ['accepted'],
                ], [
                    'accept_terms.accepted' => 'Vous devez accepter les conditions d\'utilisation.',
                    'accept_privacy.accepted' => 'Vous devez accepter la politique de confidentialité.',
                ]);
                $profile->terms_accepted_at ??= now();
                $profile->privacy_accepted_at ??= now();
                $profile->save();

                Accounts::reach($profile, Accounts::STEP_VERIFY);

                if (Accounts::completeIfReady($profile)) {
                    // E-mail déjà confirmé (Google) : directement la bienvenue.
                    return redirect()->route('individuals.register.step', Accounts::STEP_WELCOME);
                }
                if (! $request->session()->get('individuals.verification_sent_' . $user->id)) {
                    Accounts::sendVerification($user);
                    $request->session()->put('individuals.verification_sent_' . $user->id, true);
                }

                return redirect()->route('individuals.register.step', Accounts::STEP_VERIFY);

            default:
                abort(404);
        }

        Accounts::reach($profile, $step + 1);

        return redirect()->route('individuals.register.step', $step + 1);
    }

    /* ------------------------------------------------------------------ */

    private function context(Request $request): array
    {
        $user = $request->user();
        $profile = Accounts::profileOf($user);
        // Une entreprise inscrite ici garde sa page de bienvenue.
        if (! Accounts::isIndividual($user) && ! $profile?->isBusiness()) {
            abort(403, 'Ce parcours est réservé aux comptes créés sur le site.');
        }
        abort_unless($profile, 404);
        if ($profile->moderation_status !== 'active' || ! $user->is_active) {
            abort(403, 'Votre compte est suspendu.');
        }

        return [$user, $profile];
    }

    /** On ne saute pas d'étape ; une fois l'inscription terminée, seules 7 et /app restent. */
    private function guardStep(IndividualProfile $profile, int $step)
    {
        if ($step < 1 || $step > Accounts::STEP_WELCOME) {
            abort(404);
        }
        if ($profile->onboarding_completed_at) {
            return $step === Accounts::STEP_WELCOME ? null : redirect()->to(PassageEntreprise::atterrissage($profile->user));
        }
        if ($step === Accounts::STEP_WELCOME) {
            return Accounts::completeIfReady($profile) ? null
                : redirect()->route('individuals.register.step', min($profile->onboarding_step, Accounts::STEP_VERIFY));
        }
        if ($step > $profile->onboarding_step) {
            return redirect()->route('individuals.register.step', $profile->onboarding_step);
        }

        return null;
    }

    private function accountRules($user): array
    {
        $unique = Rule::unique('users', 'email');
        if ($user) {
            $unique->ignore($user->id);
        }
        $password = Password::min(8)->letters()->numbers();

        return [
            'first_name' => ['required', 'string', 'max:80'],
            'last_name' => ['required', 'string', 'max:80'],
            'email' => ['required', 'string', 'email:rfc', 'max:255', $unique],
            // À la création : obligatoire. En revenant sur l'étape : facultatif.
            'password' => $user ? ['nullable', 'confirmed', $password] : ['required', 'confirmed', $password],
        ];
    }

    private function personalRules(): array
    {
        $kb = config('individuals.limits.avatar_kb', 4096);

        return [
            'country_id' => ['required', 'integer', Rule::exists('countries', 'id')],
            'city' => ['required', 'string', 'max:120'],
            'avatar' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:' . $kb, 'dimensions:min_width=100,min_height=100,max_width=8000,max_height=8000'],
            'bio' => ['nullable', 'string', 'max:600'],
            'website' => ['nullable', 'url:http,https', 'max:255'],
            'social' => ['nullable', 'array'],
            'social.*' => ['nullable', 'url:http,https', 'max:255'],
        ];
    }

    private function attributes(): array
    {
        return [
            'first_name' => 'prénom', 'last_name' => 'nom', 'email' => 'adresse e-mail',
            'password' => 'mot de passe', 'country_id' => 'pays', 'city' => 'ville',
            'avatar' => 'photo de profil', 'bio' => 'présentation', 'website' => 'site web',
            'entreprise.nom' => 'nom de l\'entreprise', 'entreprise.telephone' => 'téléphone',
            'entreprise.adresse' => 'adresse', 'entreprise.code_postal' => 'code postal',
        ];
    }

    private function countries()
    {
        return Country::query()->select('id', 'name')->orderBy('name')->get();
    }

    private function countryName($id): ?string
    {
        return $id ? Country::whereKey($id)->value('name') : null;
    }

    /** Conserve les paramètres de campagne de la première visite. */
    private function captureUtm(Request $request): void
    {
        $utm = array_filter($request->only(config('individuals.utm_keys', [])), fn ($v) => is_string($v) && $v !== '');
        if ($utm && ! $request->session()->has('individuals.utm')) {
            $request->session()->put('individuals.utm', array_map(fn ($v) => mb_substr($v, 0, 120), $utm));
        }
    }
}
