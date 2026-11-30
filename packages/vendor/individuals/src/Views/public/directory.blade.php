@extends('individuals::layouts.public')

@section('title', 'Membres de la communauté — Go Exploria')
@section('description', 'Découvrez les explorateurs de Go Exploria : leurs récits de voyage, photos et vidéos.')
@section('canonical', route('individuals.index'))
@if (request()->hasAny(['q', 'country', 'city', 'category', 'page'])) @section('robots', 'noindex, follow') @endif

@section('content')
    <div style="background:linear-gradient(135deg,#1a2942,#2c4a78);color:#fff;padding:2.6rem 0 2rem">
        <div class="gx-wrap">
            <h1 style="color:#fff;margin:0">La communauté des explorateurs</h1>
            <p style="color:#c9d5e8;margin:.4rem 0 0">Voyageurs, photographes et conteurs qui partagent leurs découvertes.</p>
            <p style="margin:.8rem 0 0"><a class="gx-btn gx-btn-gold gx-btn-sm" href="{{ route('individuals.discover') }}"><i class="fas fa-compass"></i> Découvrir leurs contenus</a></p>
        </div>
    </div>

    <div class="gx-wrap">
        <form class="gx-filters" method="GET" role="search">
            <input class="gx-input" name="q" value="{{ $filters['q'] }}" placeholder="Nom, mot-clé…" aria-label="Rechercher un membre">
            <select class="gx-select" name="country" aria-label="Pays">
                <option value="">Tous les pays</option>
                @foreach ($countries as $c)<option value="{{ $c }}" @selected($filters['country'] === $c)>{{ $c }}</option>@endforeach
            </select>
            <input class="gx-input" name="city" value="{{ $filters['city'] }}" placeholder="Ville" aria-label="Ville">
            <select class="gx-select" name="category" aria-label="Thème des articles">
                <option value="">Tous les thèmes</option>
                @foreach ($categories as $k => $l)<option value="{{ $k }}" @selected($filters['category'] === $k)>{{ $l }}</option>@endforeach
            </select>
            <button class="gx-btn gx-btn-primary"><i class="fas fa-search"></i> Rechercher</button>
        </form>

        @if ($profiles->count())
            <p class="gx-hint">{{ $profiles->total() }} membre(s)</p>
            <div class="gx-grid gx-grid-4">
                @foreach ($profiles as $p)
                    <a class="gx-person" href="{{ $p->public_url }}">
                        <div class="av" @if($p->avatar_url) style="background-image:url('{{ $p->avatar_url }}')" @endif>@unless($p->avatar_url){{ $p->initials }}@endunless</div>
                        <h3>{{ $p->full_name }}</h3>
                        @if ($p->headline)<p>{{ \Illuminate\Support\Str::limit($p->headline, 70) }}</p>@endif
                        <p>@if($p->location)<i class="fas fa-map-marker-alt"></i> {{ $p->location }} · @endif{{ $postCounts[$p->user_id] ?? 0 }} article(s)</p>
                    </a>
                @endforeach
            </div>
            {{ $profiles->links('individuals::partials.pagination') }}
        @else
            <div class="gx-card gx-empty" style="margin-top:1rem"><i class="fas fa-user-friends"></i>Aucun membre ne correspond à votre recherche.</div>
        @endif
    </div>
@endsection
