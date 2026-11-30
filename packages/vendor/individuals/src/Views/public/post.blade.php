@extends('individuals::layouts.public')

@php
    $url = route('individuals.post', [$profile->username, $post->slug]);
    $seoTitle = $post->seo_title ?: $post->title;
    $seoDesc = $post->seo_description ?: $post->summary;
@endphp

@section('title', $seoTitle . ' — ' . $profile->full_name . ' | Go Exploria')
@section('description', $seoDesc)
@section('canonical', $url)
@if ($isPreview) @section('robots', 'noindex, nofollow') @endif

@push('meta')
    <meta property="og:type" content="article">
    <meta property="og:title" content="{{ $seoTitle }}">
    <meta property="og:description" content="{{ $seoDesc }}">
    <meta property="og:url" content="{{ $url }}">
    <meta property="og:image" content="{{ $post->featured_image_url ?: ($profile->avatar_url ?: asset('logo.png')) }}">
    @if ($post->published_at)<meta property="article:published_time" content="{{ $post->published_at->toIso8601String() }}">@endif
    <meta property="article:author" content="{{ $profile->public_url }}">
    @foreach ((array) $post->tags as $tag)<meta property="article:tag" content="{{ $tag }}">@endforeach
    <meta name="twitter:card" content="summary_large_image">
    <script type="application/ld+json">{!! json_encode(array_filter([
        '@context' => 'https://schema.org', '@type' => 'BlogPosting',
        'headline' => $post->title, 'description' => $seoDesc, 'image' => $post->featured_image_url,
        'datePublished' => $post->published_at?->toIso8601String(), 'dateModified' => $post->updated_at?->toIso8601String(),
        'author' => ['@type' => 'Person', 'name' => $profile->full_name, 'url' => $profile->public_url],
        'mainEntityOfPage' => $url, 'keywords' => implode(', ', (array) $post->tags),
    ]), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) !!}</script>
@endpush

@section('content')
    @if ($isPreview)
        <div class="gx-alert gx-alert-warn" style="margin:0;border-radius:0;justify-content:center">
            <i class="fas fa-eye"></i> Aperçu — {{ $post->isPublished() ? 'article publié' : 'non visible du public' }}.
            <a href="{{ route('app.blogs.edit', $post->id) }}">Retour à l'édition</a>
        </div>
    @endif

    <article class="gx-wrap" style="max-width:820px;padding-top:2rem">
        <nav aria-label="Fil d'Ariane" class="gx-hint" style="margin-bottom:1rem">
            <a href="{{ route('individuals.index') }}">Membres</a> › <a href="{{ $profile->public_url }}">{{ $profile->full_name }}</a> › Article
        </nav>
        @if ($post->category_label)<a class="gx-badge" href="{{ route('individuals.discover', ['category' => $post->category]) }}">{{ $post->category_label }}</a>@endif
        <h1 style="font-size:clamp(1.7rem,4vw,2.5rem);margin:.6rem 0">{{ $post->title }}</h1>
        @if ($post->excerpt)<p style="font-size:1.15rem;color:#5b6b82;margin-top:0">{{ $post->excerpt }}</p>@endif

        <div style="display:flex;align-items:center;gap:.8rem;margin:1.2rem 0;flex-wrap:wrap">
            <a href="{{ $profile->public_url }}" style="display:flex;align-items:center;gap:.6rem;color:inherit;text-decoration:none">
                <span class="gx-profile-av" style="width:44px;height:44px;border-width:2px;font-size:1rem;{{ $profile->avatar_url ? "background-image:url('".$profile->avatar_url."')" : '' }}">@unless($profile->avatar_url){{ $profile->initials }}@endunless</span>
                <strong>{{ $profile->full_name }}</strong>
            </a>
            <span class="gx-hint" style="margin:0">{{ $post->published_at?->translatedFormat('d F Y') ?? 'Non publié' }} · {{ $post->reading_time }} min de lecture</span>
        </div>

        @if ($post->featured_image_url)
            <img src="{{ $post->featured_image_url }}" alt="" style="width:100%;border-radius:16px;margin-bottom:1.5rem;aspect-ratio:16/9;object-fit:cover">
        @endif

        {{-- Contenu nettoyé à l'enregistrement ET à l'affichage (défense en profondeur). --}}
        <div class="gx-prose">{!! \Vendor\Individuals\Support\HtmlSanitizer::clean($post->content) !!}</div>

        @if (! empty($post->tags))
            <div style="display:flex;gap:.4rem;flex-wrap:wrap;margin:2rem 0 1rem">
                @foreach ((array) $post->tags as $tag)
                    <a class="gx-badge" href="{{ route('individuals.discover', ['tag' => $tag]) }}">#{{ $tag }}</a>
                @endforeach
            </div>
        @endif

        <div class="gx-card" style="display:flex;justify-content:space-between;align-items:center;gap:1rem;flex-wrap:wrap;margin-top:1.5rem">
            <strong>Partager cet article</strong>
            @include('individuals::partials.share', ['shareUrl' => $url, 'shareTitle' => $post->title])
        </div>

        @if ($related->count())
            <section class="gx-section">
                <h2>Du même auteur</h2>
                <div class="gx-grid gx-grid-3">
                    @foreach ($related as $r)
                        @include('individuals::public.partials.post-card', ['post' => $r, 'author' => $profile])
                    @endforeach
                </div>
            </section>
        @endif
    </article>
@endsection
