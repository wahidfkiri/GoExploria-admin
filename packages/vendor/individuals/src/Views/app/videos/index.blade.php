@extends('individuals::layouts.app')

@section('title', 'Mes vidéos — Go Exploria')
@section('page_title', 'Mes vidéos')
@section('page_actions')
    <a class="gx-btn gx-btn-gold gx-btn-sm" href="{{ route('app.videos.create') }}"><i class="fas fa-plus"></i> Ajouter une vidéo</a>
@endsection

@section('content')
    @if ($videos->count())
        <div class="gx-grid gx-grid-3">
            @foreach ($videos as $v)
                <div class="gx-card" style="padding:0;overflow:hidden">
                    <div style="aspect-ratio:16/9;background:#1a2942 center/cover;position:relative;{{ $v->thumbnail_url ? "background-image:url('".$v->thumbnail_url."')" : '' }}">
                        <span style="position:absolute;inset:0;display:grid;place-items:center;color:#fff;font-size:2rem;text-shadow:0 2px 10px rgba(0,0,0,.5)"><i class="fas fa-play-circle"></i></span>
                        <span style="position:absolute;top:.5rem;left:.5rem;display:flex;gap:.3rem">
                            <span class="gx-badge">{{ $v->isExternalVideo() ? ucfirst($v->metadata['provider'] ?? 'lien') : 'Fichier' }}</span>
                            @if ($v->status !== 'published')<span class="gx-badge gx-badge-draft">Brouillon</span>@endif
                            @unless ($v->is_public)<span class="gx-badge gx-badge-private"><i class="fas fa-lock"></i> Privée</span>@endunless
                        </span>
                    </div>
                    <div style="padding:1rem">
                        <strong>{{ $v->display_title }}</strong>
                        <div class="gx-hint">{{ $v->views_count }} vue(s) · {{ $v->created_at?->diffForHumans() }}</div>
                        <div style="display:flex;gap:.4rem;margin-top:.7rem">
                            <a class="gx-btn gx-btn-light gx-btn-sm" href="{{ route('app.videos.edit', $v->id) }}"><i class="fas fa-pen"></i> Modifier</a>
                            @if ($v->isVisibleToPublic())
                                <a class="gx-btn gx-btn-light gx-btn-sm" href="{{ route('individuals.video', [$me->username, $v->id]) }}" target="_blank" rel="noopener"><i class="fas fa-external-link-alt"></i></a>
                            @endif
                            <form method="POST" action="{{ route('app.videos.destroy', $v->id) }}" data-confirm="Supprimer définitivement cette vidéo ?" style="margin-left:auto">@csrf @method('DELETE')<button class="gx-btn gx-btn-danger gx-btn-sm"><i class="fas fa-trash"></i></button></form>
                        </div>
                    </div>
                </div>
            @endforeach
        </div>
        {{ $videos->links('individuals::partials.pagination') }}
    @else
        <div class="gx-card gx-empty"><i class="fas fa-film"></i>Aucune vidéo. Ajoutez un fichier ou un lien YouTube / Vimeo.<br><br>
            <a class="gx-btn gx-btn-primary" href="{{ route('app.videos.create') }}">Ajouter une vidéo</a></div>
    @endif
@endsection
