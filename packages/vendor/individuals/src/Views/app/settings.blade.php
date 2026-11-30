@extends('individuals::layouts.app')

@section('title', 'Paramètres — Go Exploria')
@section('page_title', 'Paramètres du compte')

@section('content')
<div class="gx-grid gx-grid-3" style="grid-template-columns:repeat(2,1fr)">
    <form class="gx-card" method="POST" action="{{ route('app.settings.email') }}">
        @csrf @method('PUT')
        <div class="gx-card-head"><h2>Adresse e-mail</h2></div>
        <div class="gx-field">
            <label class="gx-label" for="email">Nouvelle adresse</label>
            <input class="gx-input @error('email') is-invalid @enderror" type="email" id="email" name="email" required value="{{ old('email', auth()->user()->email) }}">
            @error('email')<div class="gx-error">{{ $message }}</div>@enderror
        </div>
        <div class="gx-field">
            <label class="gx-label" for="cur_pw_email">Mot de passe actuel</label>
            <input class="gx-input" type="password" id="cur_pw_email" name="current_password" autocomplete="current-password" @disabled(! $me->has_password)>
        </div>
        <p class="gx-hint">Un lien de confirmation sera envoyé à la nouvelle adresse. @if(auth()->user()->google_id)La connexion Google sera dissociée.@endif</p>
        <button class="gx-btn gx-btn-primary" @disabled(! $me->has_password)>Changer d'adresse</button>
    </form>

    <form class="gx-card" method="POST" action="{{ route('app.settings.password') }}">
        @csrf @method('PUT')
        <div class="gx-card-head"><h2>{{ $me->has_password ? 'Mot de passe' : 'Définir un mot de passe' }}</h2></div>
        @unless ($me->has_password)
            <p class="gx-hint">Votre compte a été créé avec Google. Un mot de passe vous permet aussi de vous connecter par e-mail.</p>
        @endunless
        @if ($me->has_password)
            <div class="gx-field">
                <label class="gx-label" for="current_password">Mot de passe actuel</label>
                <input class="gx-input @error('current_password') is-invalid @enderror" type="password" id="current_password" name="current_password" autocomplete="current-password" required>
                @error('current_password')<div class="gx-error">{{ $message }}</div>@enderror
            </div>
        @endif
        <div class="gx-field">
            <label class="gx-label" for="password">Nouveau mot de passe</label>
            <input class="gx-input @error('password') is-invalid @enderror" type="password" id="password" name="password" autocomplete="new-password" minlength="8" required>
            @error('password')<div class="gx-error">{{ $message }}</div>@enderror
        </div>
        <div class="gx-field">
            <label class="gx-label" for="password_confirmation">Confirmer</label>
            <input class="gx-input" type="password" id="password_confirmation" name="password_confirmation" autocomplete="new-password" required>
        </div>
        <button class="gx-btn gx-btn-primary">Enregistrer</button>
    </form>

    <form class="gx-card" method="POST" action="{{ route('app.settings.notifications') }}">
        @csrf @method('PUT')
        <div class="gx-card-head"><h2>Notifications par e-mail</h2></div>
        @foreach ([
            'contact_messages' => 'Quand un visiteur m\'écrit depuis mon profil',
            'platform_news' => 'Nouveautés de Go Exploria',
            'monthly_stats' => 'Résumé mensuel de mes statistiques',
        ] as $key => $label)
            <label class="gx-check" style="margin-bottom:.6rem"><input type="checkbox" name="notify[{{ $key }}]" value="1" @checked($prefs[$key] ?? false)> <span>{{ $label }}</span></label>
        @endforeach
        <button class="gx-btn gx-btn-primary" style="margin-top:.4rem">Enregistrer</button>
    </form>

    <form class="gx-card" method="POST" action="{{ route('app.settings.privacy') }}" id="privacy">
        @csrf @method('PUT')
        <div class="gx-card-head"><h2>Confidentialité</h2></div>
        <div class="gx-field">
            <label class="gx-check"><input type="radio" name="visibility" value="public" @checked($me->visibility === 'public')> <span><strong>Profil public</strong> — visible dans l'annuaire, les recherches et par les moteurs.</span></label>
            <label class="gx-check" style="margin-top:.5rem"><input type="radio" name="visibility" value="private" @checked($me->visibility === 'private')> <span><strong>Profil privé</strong> — votre page et vos contenus sont masqués.</span></label>
        </div>
        <label class="gx-check" style="margin-bottom:.8rem"><input type="checkbox" name="allow_contact" value="1" @checked($me->allow_contact)> <span>Autoriser les visiteurs à m'écrire (mon e-mail reste caché)</span></label>
        <button class="gx-btn gx-btn-primary">Enregistrer</button>
    </form>
</div>

<div class="gx-card" style="margin-top:1.2rem;border-color:#f1c6c6">
    <div class="gx-card-head"><h2 style="color:#c62828">Supprimer mon compte</h2></div>
    <p>Supprime définitivement votre profil, vos articles, photos, vidéos, messages et statistiques. Cette action est irréversible.</p>
    <form method="POST" action="{{ route('app.settings.destroy') }}" data-confirm="Supprimer définitivement votre compte et tous vos contenus ?" style="display:flex;gap:.6rem;flex-wrap:wrap;align-items:flex-end">
        @csrf @method('DELETE')
        @if ($me->has_password)
            <div class="gx-field" style="margin:0;min-width:240px">
                <label class="gx-label" for="del_pw">Mot de passe</label>
                <input class="gx-input" type="password" id="del_pw" name="current_password" autocomplete="current-password" required>
            </div>
        @else
            <div class="gx-field" style="margin:0;min-width:240px">
                <label class="gx-label" for="del_confirm">Tapez SUPPRIMER</label>
                <input class="gx-input" id="del_confirm" name="confirm" required>
            </div>
        @endif
        <button class="gx-btn gx-btn-danger"><i class="fas fa-trash"></i> Supprimer définitivement</button>
    </form>
</div>
@endsection
