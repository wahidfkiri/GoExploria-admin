@extends('individuals::layouts.auth')

@section('title', 'Conditions — Inscription Go Exploria')

@section('step')
    <h2>Conditions et confidentialité</h2>
    <p class="sub">Dernière étape avant la vérification de votre adresse.</p>

    <div class="gx-alert gx-alert-info">
        <i class="fas fa-shield-alt"></i>
        <span>Votre adresse e-mail n'est jamais affichée publiquement. Seuls les contenus que vous publiez explicitement sont visibles, et vous pouvez rendre votre profil privé ou supprimer votre compte à tout moment.</span>
    </div>

    <form method="POST" action="{{ route('individuals.register.save', 5) }}" novalidate data-gx-validate>
        @csrf
        <div class="gx-field">
            <label class="gx-check">
                <input type="checkbox" name="accept_terms" value="1" required @checked(old('accept_terms', $profile->terms_accepted_at))>
                <span>J'accepte les <a href="{{ route('terms.conditions') }}" target="_blank" rel="noopener">conditions d'utilisation</a> de Go Exploria.</span>
            </label>
            @error('accept_terms')<div class="gx-error">{{ $message }}</div>@enderror
        </div>
        <div class="gx-field">
            <label class="gx-check">
                <input type="checkbox" name="accept_privacy" value="1" required @checked(old('accept_privacy', $profile->privacy_accepted_at))>
                <span>J'ai lu la <a href="{{ route('privacy.policy') }}" target="_blank" rel="noopener">politique de confidentialité</a> et j'accepte le traitement de mes données pour la gestion de mon compte.</span>
            </label>
            @error('accept_privacy')<div class="gx-error">{{ $message }}</div>@enderror
        </div>

        <div class="gx-actions">
            <a class="gx-btn gx-btn-light" href="{{ route('individuals.register.step', 4) }}"><i class="fas fa-arrow-left"></i> Retour</a>
            <button class="gx-btn gx-btn-primary" type="submit">
                {{ $user->email_verified_at ? 'Terminer' : 'Vérifier mon e-mail' }} <i class="fas fa-arrow-right"></i>
            </button>
        </div>
    </form>
@endsection

@push('scripts')
    @include('individuals::partials.validate-script')
@endpush
