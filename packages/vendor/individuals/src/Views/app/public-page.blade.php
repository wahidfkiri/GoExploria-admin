@extends('individuals::layouts.app')

@section('title', 'Ma page publique — Go Exploria')
@section('page_title', 'Ma page publique')
@section('page_actions')
    <a class="gx-btn gx-btn-gold gx-btn-sm" href="{{ $url }}" target="_blank" rel="noopener"><i class="fas fa-eye"></i> Prévisualiser</a>
@endsection

@section('content')
    @unless ($discoverable)
        <div class="gx-alert gx-alert-warn"><i class="fas fa-eye-slash"></i>
            <span>Votre page n'est pas visible du public
                @if ($me->visibility !== 'public') (profil privé — <a href="{{ route('app.settings') }}#privacy">changer</a>)
                @elseif (! auth()->user()->email_verified_at) (adresse e-mail à confirmer)
                @endif.
                Vous seul pouvez la consulter.</span>
        </div>
    @endunless

    <div class="gx-grid gx-grid-2" style="margin-bottom:1.2rem">
        <div class="gx-card">
            <div class="gx-card-head"><h2>Adresse de votre page</h2></div>
            <div class="gx-copy">
                <input class="gx-input" value="{{ $url }}" readonly id="pubUrl" aria-label="Adresse publique">
                <button class="gx-btn gx-btn-primary" type="button" onclick="navigator.clipboard.writeText(document.getElementById('pubUrl').value);this.textContent='Copié !'">Copier</button>
            </div>
            <p class="gx-hint">Modifiable dans <a href="{{ route('app.profile.edit') }}">Mon profil</a>.</p>
            <div class="gx-card-head" style="margin-top:1rem"><h2>Partager</h2></div>
            @include('individuals::partials.share', ['shareUrl' => $url, 'shareTitle' => $me->full_name . ' sur Go Exploria'])
        </div>
        <div class="gx-card">
            <div class="gx-card-head"><h2>Contenu affiché</h2></div>
            <ul class="gx-list">
                <li><span class="ic"><i class="fas fa-pen-nib"></i></span>{{ $visible['posts'] }} article(s) publié(s)</li>
                <li><span class="ic"><i class="fas fa-images"></i></span>{{ $visible['photos'] }} photo(s) publique(s)</li>
                <li><span class="ic"><i class="fas fa-video"></i></span>{{ $visible['videos'] }} vidéo(s) publique(s)</li>
                <li><span class="ic"><i class="fas fa-lock"></i></span><span class="gx-hint" style="margin:0">Masqués : {{ $hidden['drafts'] }} brouillon(s), {{ $hidden['private_media'] }} média(s) privé(s)</span></li>
            </ul>
        </div>
    </div>

    <div class="gx-grid gx-grid-2">
        <div class="gx-card">
            <div class="gx-card-head"><h2>Statistiques (30 jours)</h2>
                <span class="gx-hint" style="margin:0">Profil : <strong>{{ $last30['profile'] ?? 0 }}</strong> · Articles : <strong>{{ $last30['post'] ?? 0 }}</strong> · Vidéos : <strong>{{ $last30['video'] ?? 0 }}</strong></span>
            </div>
            @php $max = max(1, collect($daily)->map(fn ($d) => array_sum($d))->max()); @endphp
            <div class="gx-chart">
                @foreach ($daily as $jour => $v)
                    @php $t = array_sum($v); @endphp
                    <span style="height:{{ max(2, round($t / $max * 100)) }}%" data-tip="{{ \Illuminate\Support\Carbon::parse($jour)->format('d/m') }} : {{ $t }}"></span>
                @endforeach
            </div>
            <p class="gx-hint">Une vue = un visiteur par jour. Vos propres visites et les robots ne sont pas comptés. Total depuis l'inscription : {{ $me->profile_views }} vue(s) du profil.</p>
        </div>
        <div class="gx-card">
            <div class="gx-card-head"><h2>Articles les plus lus</h2></div>
            @if ($topPosts->count())
                <ul class="gx-list">
                    @foreach ($topPosts as $p)
                        <li><a href="{{ route('individuals.post', [$me->username, $p->slug]) }}" target="_blank" rel="noopener">{{ \Illuminate\Support\Str::limit($p->title, 50) }}</a><time>{{ $p->views_count }} lecture(s)</time></li>
                    @endforeach
                </ul>
            @else
                <div class="gx-empty"><i class="fas fa-chart-line"></i>Publiez un article pour voir ses statistiques.</div>
            @endif
        </div>
    </div>
@endsection
