@extends('individuals::layouts.app')

@section('title', 'Mon espace — Go Exploria')
@section('page_title', 'Aperçu')
@section('page_actions')
    <a class="gx-btn gx-btn-gold gx-btn-sm" href="{{ route('app.blogs.create') }}"><i class="fas fa-plus"></i> Nouvel article</a>
@endsection

@section('content')
    <div class="gx-card" style="margin-bottom:1.2rem;background:linear-gradient(120deg,#1a2942,#2c4a78);color:#fff;border:0">
        <div style="display:flex;justify-content:space-between;gap:1.5rem;flex-wrap:wrap;align-items:center">
            <div>
                <h2 style="color:#fff;margin:0 0 .3rem">Bonjour {{ $me->first_name }} 👋</h2>
                <p style="margin:0;color:#c9d5e8">Bienvenue dans votre espace d'exploration. Que partagez-vous aujourd'hui ?</p>
            </div>
            <div style="min-width:240px;flex:0 1 320px">
                <div style="display:flex;justify-content:space-between;font-size:.85rem;font-weight:700;margin-bottom:.4rem">
                    <span>Profil complété</span><span style="color:#f0c14b">{{ $completion['percent'] }} %</span>
                </div>
                <div class="gx-progress" role="progressbar" aria-valuenow="{{ $completion['percent'] }}" aria-valuemin="0" aria-valuemax="100" style="background:rgba(255,255,255,.18)"><span style="width:{{ $completion['percent'] }}%"></span></div>
            </div>
        </div>
    </div>

    <div class="gx-grid gx-grid-3" style="margin-bottom:1.2rem">
        @foreach ([
            ['fa-pen-nib', $stats['posts'], 'Articles publiés', $stats['drafts'] . ' brouillon(s)'],
            ['fa-images', $stats['media'], 'Photos', null],
            ['fa-video', $stats['videos'], 'Vidéos', null],
            ['fa-eye', $stats['profile_views'], 'Vues du profil', null],
            ['fa-book-open', $stats['post_views'], 'Lectures d\'articles', null],
            ['fa-envelope', $unreadMessages, 'Messages non lus', null],
        ] as [$icon, $value, $label, $extra])
            <div class="gx-card gx-stat">
                <div class="ic"><i class="fas {{ $icon }}"></i></div>
                <div><div class="v">{{ number_format($value, 0, ',', ' ') }}</div><div class="l">{{ $label }}@if($extra) · {{ $extra }}@endif</div></div>
            </div>
        @endforeach
    </div>

    <div class="gx-grid gx-grid-2">
        <div class="gx-card">
            <div class="gx-card-head"><h2>Vues des 30 derniers jours</h2></div>
            @php $max = max(1, collect($daily)->map(fn ($d) => array_sum($d))->max()); @endphp
            <div class="gx-chart" aria-label="Vues quotidiennes (profil, articles et vidéos)">
                @foreach ($daily as $jour => $v)
                    @php $t = array_sum($v); @endphp
                    <span style="height:{{ max(2, round($t / $max * 100)) }}%" data-tip="{{ \Illuminate\Support\Carbon::parse($jour)->format('d/m') }} : {{ $t }}"></span>
                @endforeach
            </div>

            <div class="gx-card-head" style="margin-top:1.4rem"><h2>Activité récente</h2></div>
            @if (count($activities))
                <ul class="gx-list">
                    @foreach ($activities as $a)
                        <li><span class="ic"><i class="fas {{ $a['icon'] }}"></i></span><a href="{{ $a['url'] }}">{{ \Illuminate\Support\Str::limit($a['text'], 80) }}</a><time datetime="{{ $a['at']->toIso8601String() }}">{{ $a['at']->diffForHumans() }}</time></li>
                    @endforeach
                </ul>
            @else
                <div class="gx-empty"><i class="fas fa-seedling"></i>Rien encore — publiez votre premier contenu !</div>
            @endif
        </div>

        <div class="gx-card">
            <div class="gx-card-head"><h2>Prochaines étapes</h2></div>
            @if (count($completion['missing']))
                <ul class="gx-list">
                    @foreach ($completion['missing'] as $m)
                        <li><span class="ic"><i class="far fa-circle"></i></span><a href="{{ $m['url'] }}">{{ $m['label'] }}</a></li>
                    @endforeach
                </ul>
            @else
                <div class="gx-empty"><i class="fas fa-trophy"></i>Profil complet. Bravo !</div>
            @endif
            <div style="margin-top:1rem;display:grid;gap:.5rem">
                <a class="gx-btn gx-btn-light gx-btn-block" href="{{ route('app.media.index') }}"><i class="fas fa-upload"></i> Ajouter des photos</a>
                <a class="gx-btn gx-btn-light gx-btn-block" href="{{ route('app.videos.create') }}"><i class="fas fa-video"></i> Ajouter une vidéo</a>
                <a class="gx-btn gx-btn-light gx-btn-block" href="{{ $me->public_url }}" target="_blank" rel="noopener"><i class="fas fa-eye"></i> Voir mon profil public</a>
            </div>
        </div>
    </div>
@endsection
