@extends('individuals::layouts.base')

@section('robots', 'noindex, nofollow')

@section('body')
@php
    $nav = [
        ['app.home', 'fa-th-large', 'Aperçu', 'app.home'],
        ['app.profile.edit', 'fa-user', 'Mon profil', 'app.profile.*'],
        ['app.blogs.index', 'fa-pen-nib', 'Mes articles', 'app.blogs.*'],
        ['app.media.index', 'fa-images', 'Mes photos', 'app.media.*'],
        ['app.videos.index', 'fa-video', 'Mes vidéos', 'app.videos.*'],
        ['app.public-page', 'fa-globe', 'Ma page publique', 'app.public-page'],
        ['app.messages.index', 'fa-envelope', 'Messages', 'app.messages.*'],
        ['app.settings', 'fa-cog', 'Paramètres', 'app.settings*'],
    ];
@endphp
<div class="gx-app">
    <aside class="gx-side" id="gxSide" aria-label="Navigation de l'espace personnel">
        <a href="{{ url('/') }}" class="gx-logo"><img src="{{ asset('logo.png') }}" alt="Go Exploria"></a>
        <div class="gx-side-me">
            <div class="av" @if($me->avatar_url) style="background-image:url('{{ $me->avatar_url }}')" @endif>@unless($me->avatar_url){{ $me->initials }}@endunless</div>
            <div><strong>{{ $me->full_name }}</strong><small>Compte particulier</small></div>
        </div>
        <ul class="gx-nav">
            @foreach ($nav as [$route, $icon, $label, $pattern])
                <li><a href="{{ route($route) }}" class="{{ request()->routeIs($pattern) ? 'active' : '' }}" @if(request()->routeIs($pattern)) aria-current="page" @endif>
                    <i class="fas {{ $icon }}"></i>{{ $label }}
                    @if ($route === 'app.messages.index' && $unreadMessages > 0)<span class="count">{{ $unreadMessages }}</span>@endif
                </a></li>
            @endforeach
        </ul>
        <div class="gx-side-foot">
            <ul class="gx-nav">
                <li><a href="{{ $me->public_url }}" target="_blank" rel="noopener"><i class="fas fa-external-link-alt"></i>Voir mon profil</a></li>
                <li><a href="{{ route('individuals.index') }}"><i class="fas fa-users"></i>Communauté</a></li>
                <li>
                    <form method="POST" action="{{ route('logout') }}">@csrf
                        <button type="submit" class="gx-btn gx-btn-block" style="justify-content:flex-start;background:transparent;color:#cfd8e6;padding:.65rem .8rem"><i class="fas fa-sign-out-alt" style="width:18px;color:#8ea2c0"></i>Se déconnecter</button>
                    </form>
                </li>
            </ul>
        </div>
    </aside>

    <div class="gx-main">
        <header class="gx-top">
            <div style="display:flex;align-items:center;gap:.8rem">
                <button class="gx-burger" type="button" aria-label="Menu" aria-controls="gxSide" onclick="document.getElementById('gxSide').classList.toggle('open')"><i class="fas fa-bars"></i></button>
                <h1>@yield('page_title')</h1>
            </div>
            <div style="display:flex;gap:.5rem;flex-wrap:wrap">@yield('page_actions')</div>
        </header>
        <div class="gx-content">
            @if (! auth()->user()->email_verified_at)
                <div class="gx-alert gx-alert-warn">
                    <i class="fas fa-envelope"></i>
                    <span>Confirmez votre nouvelle adresse e-mail : votre profil reste masqué au public d'ici là.
                        <form method="POST" action="{{ route('individuals.verify.resend') }}" style="display:inline">@csrf<button class="gx-btn gx-btn-light gx-btn-sm" type="submit">Renvoyer le lien</button></form>
                    </span>
                </div>
            @endif
            @include('individuals::partials.flash')
            @yield('content')
        </div>
    </div>
</div>
<script>
document.addEventListener('click', function (e) {
    var side = document.getElementById('gxSide');
    if (side.classList.contains('open') && !side.contains(e.target) && !e.target.closest('.gx-burger')) side.classList.remove('open');
});
document.querySelectorAll('form[data-confirm]').forEach(function (f) {
    f.addEventListener('submit', function (e) { if (!confirm(f.dataset.confirm)) e.preventDefault(); });
});
</script>
@endsection
