@extends('individuals::layouts.public')

@php
    $desc = \Illuminate\Support\Str::limit(trim($profile->headline . ' — ' . strip_tags((string) $profile->bio), ' —'), 158);
    $desc = $desc ?: ($profile->full_name . ' partage ses découvertes sur Go Exploria.');
    $image = $profile->cover_url ?: $profile->avatar_url ?: asset('logo.png');
@endphp

@section('title', $profile->full_name . ' — Go Exploria')
@section('description', $desc)
@section('canonical', $profile->public_url)
@if ($profile->visibility !== 'public') @section('robots', 'noindex, nofollow') @endif

@push('meta')
    <meta property="og:type" content="profile">
    <meta property="og:title" content="{{ $profile->full_name }} — Go Exploria">
    <meta property="og:description" content="{{ $desc }}">
    <meta property="og:url" content="{{ $profile->public_url }}">
    <meta property="og:image" content="{{ $image }}">
    <meta property="profile:first_name" content="{{ $profile->first_name }}">
    <meta property="profile:last_name" content="{{ $profile->last_name }}">
    <meta name="twitter:card" content="summary_large_image">
    <script type="application/ld+json">{!! json_encode([
        '@context' => 'https://schema.org', '@type' => 'ProfilePage',
        'mainEntity' => array_filter([
            '@type' => 'Person', 'name' => $profile->full_name, 'description' => $profile->headline,
            'image' => $profile->avatar_url, 'url' => $profile->public_url,
            'homeLocation' => $profile->location ? ['@type' => 'Place', 'name' => $profile->location] : null,
            'sameAs' => array_values(array_filter(array_merge([$profile->website], $profile->social_links ?? []))),
        ]),
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) !!}</script>
@endpush

@section('content')
    @if ($isOwner && ! $profile->isDiscoverable())
        <div class="gx-alert gx-alert-warn" style="margin:0;border-radius:0;justify-content:center"><i class="fas fa-eye-slash"></i> Aperçu : cette page n'est visible que par vous.</div>
    @endif

    <div class="gx-hero-cover" @if($profile->cover_url) style="background-image:url('{{ $profile->cover_url }}')" @endif></div>
    <div class="gx-wrap">
        <div class="gx-profile-head">
            <div class="gx-profile-av" @if($profile->avatar_url) style="background-image:url('{{ $profile->avatar_url }}')" @endif role="img" aria-label="{{ $profile->full_name }}">
                @unless($profile->avatar_url){{ $profile->initials }}@endunless
            </div>
            <div class="gx-profile-id">
                <h1>{{ $profile->full_name }}</h1>
                @if ($profile->headline)<div class="head">{{ $profile->headline }}</div>@endif
                <div class="gx-meta">
                    @if ($profile->location)<span><i class="fas fa-map-marker-alt"></i> {{ $profile->location }}</span>@endif
                    <span><i class="fas fa-calendar-alt"></i> Membre depuis {{ $profile->created_at->translatedFormat('F Y') }}</span>
                    <span><i class="fas fa-pen-nib"></i> {{ $posts->total() }} article(s)</span>
                </div>
            </div>
            <div style="display:flex;gap:.6rem;flex-wrap:wrap;padding-bottom:.6rem">
                @if ($isOwner)<a class="gx-btn gx-btn-primary gx-btn-sm" href="{{ route('app.profile.edit') }}"><i class="fas fa-pen"></i> Modifier</a>@endif
                @if ($profile->allow_contact && ! $isOwner)<a class="gx-btn gx-btn-gold gx-btn-sm" href="#contact"><i class="fas fa-envelope"></i> Contacter</a>@endif
            </div>
        </div>

        <div class="gx-grid gx-grid-2" style="margin-top:1.6rem;grid-template-columns:1fr 320px">
            <div>
                @if ($profile->bio)
                    <section class="gx-section" style="padding-top:.5rem">
                        <h2>À propos</h2>
                        <div class="gx-prose" style="white-space:pre-line">{{ $profile->bio }}</div>
                    </section>
                @endif

                <section class="gx-section" id="articles">
                    <h2>Articles</h2>
                    @if ($posts->count())
                        <div class="gx-grid" style="grid-template-columns:repeat(auto-fill,minmax(250px,1fr))">
                            @foreach ($posts as $post)
                                @include('individuals::public.partials.post-card', ['post' => $post, 'author' => $profile])
                            @endforeach
                        </div>
                        {{ $posts->fragment('articles')->links('individuals::partials.pagination') }}
                    @else
                        <div class="gx-card gx-empty"><i class="fas fa-feather-alt"></i>Aucun article publié pour l'instant.</div>
                    @endif
                </section>

                @if ($photos->count())
                    <section class="gx-section" id="photos">
                        <h2>Photos</h2>
                        <div class="gx-media-grid">
                            @foreach ($photos as $ph)
                                <button type="button" class="gx-media" style="padding:0;cursor:zoom-in" data-full="{{ $ph->file_url }}" aria-label="Agrandir : {{ $ph->display_title }}">
                                    <img src="{{ $ph->file_url }}" alt="{{ $ph->alt ?: $ph->display_title }}" loading="lazy">
                                </button>
                            @endforeach
                        </div>
                    </section>
                @endif

                @if ($videos->count())
                    <section class="gx-section" id="videos">
                        <h2>Vidéos</h2>
                        <div class="gx-grid" style="grid-template-columns:repeat(auto-fill,minmax(250px,1fr))">
                            @foreach ($videos as $v)
                                <a class="gx-post-card" href="{{ route('individuals.video', [$profile->username, $v->id]) }}">
                                    <div class="img" style="display:grid;place-items:center;{{ $v->thumbnail_url ? "background-image:url('".$v->thumbnail_url."')" : 'background:#1a2942' }}"><i class="fas fa-play-circle" style="font-size:2.4rem;color:#fff;text-shadow:0 2px 10px rgba(0,0,0,.5)"></i></div>
                                    <div class="body"><h3>{{ $v->display_title }}</h3>@if($v->description)<p>{{ \Illuminate\Support\Str::limit($v->description, 100) }}</p>@endif</div>
                                </a>
                            @endforeach
                        </div>
                    </section>
                @endif
            </div>

            <aside>
                @if ($profile->website || ! empty(array_filter($profile->social_links ?? [])))
                    <div class="gx-card" style="margin-bottom:1rem">
                        <h3 style="font-size:1rem">Liens</h3>
                        @if ($profile->website)<p style="margin:.3rem 0 .8rem"><a href="{{ $profile->website }}" target="_blank" rel="noopener nofollow ugc"><i class="fas fa-globe"></i> {{ parse_url($profile->website, PHP_URL_HOST) }}</a></p>@endif
                        <div class="gx-socials">
                            @foreach (array_filter($profile->social_links ?? []) as $net => $link)
                                <a href="{{ $link }}" target="_blank" rel="noopener nofollow ugc" aria-label="{{ config('individuals.social_networks.' . $net, $net) }}"><i class="fab fa-{{ $net === 'x' ? 'x-twitter' : $net }}"></i></a>
                            @endforeach
                        </div>
                    </div>
                @endif

                <div class="gx-card" style="margin-bottom:1rem">
                    <h3 style="font-size:1rem">Partager ce profil</h3>
                    @include('individuals::partials.share', ['shareUrl' => $profile->public_url, 'shareTitle' => $profile->full_name . ' sur Go Exploria'])
                </div>

                @if ($profile->allow_contact && ! $isOwner)
                    <div class="gx-card" id="contact">
                        <h3 style="font-size:1rem">Écrire à {{ $profile->first_name }}</h3>
                        @if (session('contact_sent'))
                            <div class="gx-alert gx-alert-ok"><i class="fas fa-check-circle"></i> Message envoyé. Merci !</div>
                        @else
                            <p class="gx-hint" style="margin-top:0">Votre message est transmis sans révéler l'adresse de {{ $profile->first_name }}.</p>
                            <form method="POST" action="{{ route('individuals.contact', $profile->username) }}" novalidate>
                                @csrf
                                <div class="gx-sr" aria-hidden="true"><label>Site web<input name="website_url" tabindex="-1" autocomplete="off"></label></div>
                                <div class="gx-field"><label class="gx-label" for="c_name">Votre nom</label><input class="gx-input @error('sender_name') is-invalid @enderror" id="c_name" name="sender_name" required maxlength="120" value="{{ old('sender_name') }}">@error('sender_name')<div class="gx-error">{{ $message }}</div>@enderror</div>
                                <div class="gx-field"><label class="gx-label" for="c_email">Votre e-mail</label><input class="gx-input @error('sender_email') is-invalid @enderror" type="email" id="c_email" name="sender_email" required value="{{ old('sender_email') }}">@error('sender_email')<div class="gx-error">{{ $message }}</div>@enderror</div>
                                <div class="gx-field"><label class="gx-label" for="c_subject">Sujet</label><input class="gx-input" id="c_subject" name="subject" maxlength="160" value="{{ old('subject') }}"></div>
                                <div class="gx-field"><label class="gx-label" for="c_msg">Message</label><textarea class="gx-textarea @error('message') is-invalid @enderror" id="c_msg" name="message" required minlength="10" maxlength="3000">{{ old('message') }}</textarea>@error('message')<div class="gx-error">{{ $message }}</div>@enderror</div>
                                <button class="gx-btn gx-btn-primary gx-btn-block"><i class="fas fa-paper-plane"></i> Envoyer</button>
                            </form>
                        @endif
                    </div>
                @endif
            </aside>
        </div>
    </div>

    <div class="gx-lightbox" id="lightbox" role="dialog" aria-modal="true" aria-label="Photo agrandie">
        <button type="button" aria-label="Fermer">&times;</button><img alt="">
    </div>
@endsection

@push('scripts')
<script>
(function () {
    var lb = document.getElementById('lightbox'), img = lb.querySelector('img');
    document.querySelectorAll('[data-full]').forEach(function (b) {
        b.addEventListener('click', function () { img.src = b.dataset.full; img.alt = b.getAttribute('aria-label'); lb.classList.add('open'); lb.querySelector('button').focus(); });
    });
    var fermer = function () { lb.classList.remove('open'); img.src = ''; };
    lb.addEventListener('click', function (e) { if (e.target !== img) fermer(); });
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape') fermer(); });
})();
</script>
@endpush
