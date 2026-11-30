@extends('individuals::layouts.base')

@section('body')
<header class="gx-pub-head">
    <div class="in">
        <a href="{{ url('/') }}"><img src="{{ asset('logo.png') }}" alt="Go Exploria"></a>
        <nav aria-label="Navigation principale">
            <a href="{{ route('individuals.index') }}">Membres</a>
            <a href="{{ route('individuals.discover') }}">Découvrir</a>
            @auth
                @if (\Vendor\Individuals\Support\IndividualAccounts::isIndividual(auth()->user()))
                    <a class="gx-btn gx-btn-primary gx-btn-sm" href="{{ route('app.home') }}"><i class="fas fa-th-large"></i> Mon espace</a>
                @endif
            @else
                <a href="{{ route('login') }}">Se connecter</a>
                <a class="gx-btn gx-btn-gold gx-btn-sm" href="{{ route('individuals.register') }}">Créer mon espace</a>
            @endauth
        </nav>
    </div>
</header>

@yield('content')

<footer class="gx-pub-foot">
    <div class="gx-wrap" style="display:flex;justify-content:space-between;gap:1rem;flex-wrap:wrap">
        <span>© {{ date('Y') }} Go Exploria — explorez, partagez, faites-vous découvrir.</span>
        <span><a href="{{ route('privacy.policy') }}">Confidentialité</a> · <a href="{{ route('terms.conditions') }}">Conditions</a> · <a href="{{ url('/sitemap.xml') }}">Plan du site</a></span>
    </div>
</footer>
@endsection
