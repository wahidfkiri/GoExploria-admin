@extends('individuals::layouts.public')

@section('title', 'Découvrir — récits, photos et vidéos de la communauté | Go Exploria')
@section('description', 'Articles de voyage, photos et vidéos publiés par les membres de Go Exploria.')
@section('canonical', route('individuals.discover', ['type' => $type]))
@if (request()->hasAny(['q', 'category', 'tag', 'page'])) @section('robots', 'noindex, follow') @endif

@section('content')
    <div class="gx-wrap" style="padding-top:2rem">
        <h1>Découvrir</h1>
        <nav class="gx-tabs" aria-label="Type de contenu">
            @foreach (['posts' => 'Articles', 'photos' => 'Photos', 'videos' => 'Vidéos'] as $k => $l)
                <a href="{{ route('individuals.discover', ['type' => $k]) }}" class="{{ $type === $k ? 'active' : '' }}">{{ $l }}</a>
            @endforeach
        </nav>

        <form class="gx-filters" method="GET" role="search" style="grid-template-columns:2fr 1fr auto">
            <input type="hidden" name="type" value="{{ $type }}">
            <input class="gx-input" name="q" value="{{ $filters['q'] }}" placeholder="Rechercher…" aria-label="Rechercher">
            @if ($type === 'posts')
                <select class="gx-select" name="category" aria-label="Catégorie">
                    <option value="">Toutes les catégories</option>
                    @foreach ($categories as $k => $l)<option value="{{ $k }}" @selected($filters['category'] === $k)>{{ $l }}</option>@endforeach
                </select>
            @else
                <span></span>
            @endif
            <button class="gx-btn gx-btn-primary"><i class="fas fa-search"></i></button>
        </form>

        @if ($type === 'posts' && count($popularTags))
            <div style="display:flex;gap:.4rem;flex-wrap:wrap;margin-bottom:1.2rem">
                @if ($filters['tag'])<a class="gx-badge gx-badge-draft" href="{{ route('individuals.discover') }}">#{{ $filters['tag'] }} ✕</a>@endif
                @foreach ($popularTags as $t)
                    @if ($t !== $filters['tag'])<a class="gx-badge" href="{{ route('individuals.discover', ['tag' => $t]) }}">#{{ $t }}</a>@endif
                @endforeach
            </div>
        @endif

        @if ($items->count())
            @if ($type === 'posts')
                <div class="gx-grid gx-grid-3">
                    @foreach ($items as $post)
                        @include('individuals::public.partials.post-card', ['post' => $post, 'author' => $authors[$post->user_id], 'showAuthor' => true])
                    @endforeach
                </div>
            @elseif ($type === 'photos')
                <div class="gx-media-grid">
                    @foreach ($items as $ph)
                        @php $a = $authors[$ph->user_id]; @endphp
                        <a class="gx-media" href="{{ $a->public_url }}#photos" title="{{ $ph->display_title }} — {{ $a->full_name }}">
                            <img src="{{ $ph->file_url }}" alt="{{ $ph->alt ?: $ph->display_title }}" loading="lazy">
                            <div class="meta"><span>{{ $a->full_name }}</span></div>
                        </a>
                    @endforeach
                </div>
            @else
                <div class="gx-grid gx-grid-3">
                    @foreach ($items as $v)
                        @php $a = $authors[$v->user_id]; @endphp
                        <a class="gx-post-card" href="{{ route('individuals.video', [$a->username, $v->id]) }}">
                            <div class="img" style="display:grid;place-items:center;{{ $v->thumbnail_url ? "background-image:url('".$v->thumbnail_url."')" : 'background:#1a2942' }}"><i class="fas fa-play-circle" style="font-size:2.4rem;color:#fff"></i></div>
                            <div class="body"><h3>{{ $v->display_title }}</h3><div class="foot"><span>{{ $a->full_name }}</span></div></div>
                        </a>
                    @endforeach
                </div>
            @endif
            {{ $items->links('individuals::partials.pagination') }}
        @else
            <div class="gx-card gx-empty"><i class="fas fa-compass"></i>Rien à afficher pour ces critères.</div>
        @endif
    </div>
@endsection
