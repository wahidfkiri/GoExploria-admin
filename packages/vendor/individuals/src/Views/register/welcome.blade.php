@extends('individuals::layouts.auth')

@section('title', 'Bienvenue sur Go Exploria')

@section('step')
    <div class="gx-welcome">
        <div class="seal"><i class="fas fa-compass"></i></div>
        <h2>Bienvenue sur Go Exploria, {{ $profile->first_name }} !</h2>
        @if ($profile->isBusiness())
            <p class="sub" style="font-size:1.05rem">L'espace entreprise de <strong>{{ $profile->entreprise['nom'] ?? $user->name }}</strong> est prêt.</p>

            <div class="gx-grid gx-grid-3" style="text-align:left;margin:1.4rem 0">
                <div class="gx-card" style="box-shadow:none;padding:1rem"><i class="fas fa-store" style="color:#d4af37"></i><br><strong>Complétez votre fiche</strong><br><small class="gx-hint">Coordonnées, horaires, logo.</small></div>
                <div class="gx-card" style="box-shadow:none;padding:1rem"><i class="fas fa-palette" style="color:#d4af37"></i><br><strong>Choisissez un template</strong><br><small class="gx-hint">Votre site, à vos couleurs.</small></div>
                <div class="gx-card" style="box-shadow:none;padding:1rem"><i class="fas fa-map-marked-alt" style="color:#d4af37"></i><br><strong>Placez-vous sur la carte</strong><br><small class="gx-hint">Points, photos et vidéos.</small></div>
            </div>

            <a class="gx-btn gx-btn-gold" href="{{ route('espace-entreprise') }}">Accéder à mon espace entreprise <i class="fas fa-arrow-right"></i></a>
        @else
            <p class="sub" style="font-size:1.05rem">Votre espace personnel d'exploration est prêt.</p>

            <div class="gx-grid gx-grid-3" style="text-align:left;margin:1.4rem 0">
                <div class="gx-card" style="box-shadow:none;padding:1rem"><i class="fas fa-user-edit" style="color:#d4af37"></i><br><strong>Complétez votre profil</strong><br><small class="gx-hint">Couverture, biographie, liens.</small></div>
                <div class="gx-card" style="box-shadow:none;padding:1rem"><i class="fas fa-pen-nib" style="color:#d4af37"></i><br><strong>Publiez un article</strong><br><small class="gx-hint">Racontez votre dernière découverte.</small></div>
                <div class="gx-card" style="box-shadow:none;padding:1rem"><i class="fas fa-images" style="color:#d4af37"></i><br><strong>Partagez vos photos</strong><br><small class="gx-hint">Albums publics ou privés.</small></div>
            </div>

            <a class="gx-btn gx-btn-gold" href="{{ route('app.home') }}">Accéder à mon tableau de bord <i class="fas fa-arrow-right"></i></a>
            <p class="gx-hint" style="margin-top:1rem">Votre profil public : <a href="{{ $profile->public_url }}">{{ $profile->public_url }}</a></p>
        @endif
    </div>
@endsection
