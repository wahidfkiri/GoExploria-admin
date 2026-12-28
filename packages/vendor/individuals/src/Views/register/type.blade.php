@extends('individuals::layouts.auth')

@section('title', 'Type de compte — Inscription Go Exploria')

@section('step')
    @php
        $choix = old('account_type', $profile->account_type ?? 'individual');
        $entreprise = old('entreprise', $profile->entreprise ?? []);
    @endphp
    <h2>Quel type de compte ?</h2>
    <p class="sub">Choisissez « Entreprise » pour gérer le site, la carte et la boutique de votre établissement.</p>

    <form method="POST" action="{{ route('individuals.register.save', 3) }}" novalidate data-gx-validate>
        @csrf
        <div class="gx-choice" data-group="account_type" role="radiogroup" aria-label="Type de compte">
            @foreach ($types as $key => $type)
                <label class="{{ $type['available'] ? '' : 'is-disabled' }}">
                    <input type="radio" name="account_type" value="{{ $key }}" required
                           @checked($choix === $key) @disabled(! $type['available'])>
                    <span class="ic"><i class="fas {{ $type['icon'] }}"></i></span>
                    <span class="gx-choice-body">
                        <strong>{{ $type['label'] }}</strong>
                        <small>{{ $type['description'] }}</small>
                    </span>
                    @unless ($type['available'])<span class="gx-soon">Bientôt</span>@endunless
                </label>
            @endforeach
        </div>
        @error('account_type')<div class="gx-error">{{ $message }}</div>@enderror

        @if ($types['business']['available'])
            <fieldset id="infosEntreprise" style="border:0;padding:0;margin:1.2rem 0 0;min-width:0" @if($choix !== 'business') hidden disabled @endif>
                @foreach ([
                    [['nom', 'Nom de l\'entreprise', 255, 'organization'], ['telephone', 'Téléphone', 20, 'tel']],
                    [['adresse', 'Adresse', 255, 'street-address'], ['code_postal', 'Code postal', 10, 'postal-code']],
                ] as $ligne)
                    <div class="gx-row">
                        @foreach ($ligne as [$champ, $libelle, $max, $auto])
                            <div class="gx-field">
                                <label class="gx-label" for="entreprise_{{ $champ }}">{{ $libelle }} @if($champ !== 'nom')<small>(facultatif)</small>@endif</label>
                                <input class="gx-input @error('entreprise.'.$champ) is-invalid @enderror" id="entreprise_{{ $champ }}" name="entreprise[{{ $champ }}]"
                                       maxlength="{{ $max }}" autocomplete="{{ $auto }}" @required($champ === 'nom') value="{{ $entreprise[$champ] ?? '' }}">
                                @error('entreprise.'.$champ)<div class="gx-error">{{ $message }}</div>@enderror
                            </div>
                        @endforeach
                    </div>
                @endforeach
                <p class="gx-hint">Votre espace entreprise s'ouvrira dès que votre adresse e-mail sera vérifiée.</p>
            </fieldset>
        @endif

        <div class="gx-actions">
            <a class="gx-btn gx-btn-light" href="{{ route('individuals.register.step', 2) }}"><i class="fas fa-arrow-left"></i> Retour</a>
            <button class="gx-btn gx-btn-primary" type="submit">Continuer <i class="fas fa-arrow-right"></i></button>
        </div>
    </form>
@endsection

@push('scripts')
    <script>
    // Les informations de l'entreprise ne sont demandées (et envoyées) que pour ce type de compte.
    // Écouteur posé avant celui de la validation, qui ignore les champs désactivés.
    (function () {
        var bloc = document.getElementById('infosEntreprise');
        if (!bloc) return;
        function ajuster() {
            var choisi = document.querySelector('input[name="account_type"]:checked');
            var oui = !!choisi && choisi.value === 'business';
            bloc.hidden = !oui;
            bloc.disabled = !oui;
            bloc.querySelectorAll('input').forEach(function (i) { i.disabled = !oui; });
        }
        document.querySelectorAll('input[name="account_type"]').forEach(function (r) { r.addEventListener('change', ajuster); });
        window.addEventListener('pageshow', ajuster);
        ajuster();
    })();
    </script>
    @include('individuals::partials.validate-script')
@endpush
