@extends('individuals::layouts.public')

@php $url = route('individuals.video', [$profile->username, $video->id]); @endphp

@section('title', $video->display_title . ' — ' . $profile->full_name . ' | Go Exploria')
@section('description', \Illuminate\Support\Str::limit($video->description ?: $video->display_title . ' — vidéo de ' . $profile->full_name, 158))
@section('canonical', $url)

@push('meta')
    <meta property="og:type" content="video.other">
    <meta property="og:title" content="{{ $video->display_title }}">
    <meta property="og:url" content="{{ $url }}">
    @if ($video->thumbnail_url)<meta property="og:image" content="{{ $video->thumbnail_url }}">@endif
@endpush

@section('content')
    <div class="gx-wrap" style="max-width:960px;padding-top:2rem">
        <nav class="gx-hint" style="margin-bottom:1rem"><a href="{{ $profile->public_url }}">{{ $profile->full_name }}</a> › Vidéos</nav>
        <div class="gx-video">
            @if ($video->embed_url)
                <iframe src="{{ $video->embed_url }}" title="{{ $video->display_title }}" allow="accelerometer; encrypted-media; picture-in-picture; fullscreen" allowfullscreen referrerpolicy="strict-origin-when-cross-origin"></iframe>
            @elseif ($video->file_url)
                <video src="{{ $video->file_url }}" controls preload="metadata" @if($video->thumbnail_url) poster="{{ $video->thumbnail_url }}" @endif></video>
            @endif
        </div>
        <h1 style="margin-top:1.2rem">{{ $video->display_title }}</h1>
        @if ($video->description)<p style="white-space:pre-line">{{ $video->description }}</p>@endif
        <div class="gx-card" style="display:flex;justify-content:space-between;align-items:center;gap:1rem;flex-wrap:wrap;margin-top:1.5rem">
            <a href="{{ $profile->public_url }}"><i class="fas fa-user"></i> Voir le profil de {{ $profile->full_name }}</a>
            @include('individuals::partials.share', ['shareUrl' => $url, 'shareTitle' => $video->display_title])
        </div>
    </div>
@endsection
