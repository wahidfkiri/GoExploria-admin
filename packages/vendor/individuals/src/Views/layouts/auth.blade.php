@extends('individuals::layouts.base')

@section('robots', 'noindex, nofollow')

@section('body')
<div class="gx-auth">
    <aside class="gx-auth-aside">
        <a href="{{ url('/') }}" class="gx-logo"><img src="{{ asset('logo.png') }}" alt="Go Exploria"></a>
        <h1>Explorez le monde, <span>partagez</span> vos découvertes.</h1>
        <p class="lead">Créez votre espace personnel : un profil public, votre blog de voyage, vos photos et vidéos — et faites-vous découvrir par la communauté Go Exploria.</p>
        <div class="gx-pillars">
            <div class="gx-pillar"><i class="fas fa-globe-americas"></i>Destinations du monde</div>
            <div class="gx-pillar"><i class="fas fa-map-marked-alt"></i>Cartes &amp; itinéraires</div>
            <div class="gx-pillar"><i class="fas fa-camera"></i>Photos &amp; vidéos</div>
            <div class="gx-pillar"><i class="fas fa-pen-nib"></i>Votre blog personnel</div>
        </div>
        <div class="gx-auth-art">@include('individuals::partials.illustration')</div>
    </aside>

    <main class="gx-auth-main">
        <div class="gx-auth-top">
            <a href="{{ url('/') }}"><i class="fas fa-arrow-left"></i> Retour au site</a>
            @auth
                <form method="POST" action="{{ route('logout') }}">@csrf
                    <button class="gx-btn gx-btn-light gx-btn-sm" type="submit"><i class="fas fa-sign-out-alt"></i> Se déconnecter</button>
                </form>
            @else
                <span>Déjà membre ? <a href="{{ route('login') }}"><strong>Se connecter</strong></a></span>
            @endauth
        </div>

        <div class="gx-auth-card">
            @isset($steps)
                <ol class="gx-steps" aria-label="Étapes de l'inscription">
                    @foreach ($steps as $n => $label)
                        @php $etat = $n < $step ? 'done' : ($n === $step ? 'current' : ''); @endphp
                        <li class="{{ $etat }}" @if($n === $step) aria-current="step" @endif>
                            <span class="bar"></span>
                            @if ($user && $n < $step && $n <= min($reached, 5))
                                <a class="lbl" href="{{ route('individuals.register.step', $n) }}">{{ $label }}</a>
                            @else
                                <span class="lbl">{{ $label }}</span>
                            @endif
                        </li>
                    @endforeach
                </ol>
                <div class="gx-step-count">Étape {{ $step }} sur {{ count($steps) }}</div>
            @endisset

            <div class="gx-card">
                @include('individuals::partials.flash')
                @yield('step')
            </div>
        </div>
    </main>
</div>
@endsection
