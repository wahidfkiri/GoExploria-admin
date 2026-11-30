@extends('individuals::layouts.app')

@section('title', 'Mes articles — Go Exploria')
@section('page_title', 'Mes articles')
@section('page_actions')
    <a class="gx-btn gx-btn-gold gx-btn-sm" href="{{ route('app.blogs.create') }}"><i class="fas fa-plus"></i> Nouvel article</a>
@endsection

@section('content')
    <div class="gx-card">
        <div class="gx-card-head">
            <nav class="gx-tabs" style="margin:0">
                <a href="{{ route('app.blogs.index') }}" class="{{ ! $status ? 'active' : '' }}">Tous</a>
                <a href="{{ route('app.blogs.index', ['status' => 'published']) }}" class="{{ $status === 'published' ? 'active' : '' }}">Publiés</a>
                <a href="{{ route('app.blogs.index', ['status' => 'draft']) }}" class="{{ $status === 'draft' ? 'active' : '' }}">Brouillons</a>
            </nav>
            <form method="GET" style="display:flex;gap:.4rem">
                @if($status)<input type="hidden" name="status" value="{{ $status }}">@endif
                <input class="gx-input" name="q" value="{{ request('q') }}" placeholder="Rechercher un titre…" aria-label="Rechercher">
            </form>
        </div>

        @if ($posts->count())
            <div class="gx-table-wrap">
                <table class="gx-table">
                    <thead><tr><th></th><th>Titre</th><th>Statut</th><th>Catégorie</th><th>Lectures</th><th>Mis à jour</th><th></th></tr></thead>
                    <tbody>
                    @foreach ($posts as $post)
                        <tr>
                            <td>@if($post->featured_image_url)<img class="thumb" src="{{ $post->featured_image_url }}" alt="">@else<span class="thumb" style="display:block"></span>@endif</td>
                            <td><a href="{{ route('app.blogs.edit', $post->id) }}"><strong>{{ $post->title }}</strong></a></td>
                            <td>
                                @if ($post->isPublished())<span class="gx-badge gx-badge-ok">Publié</span>
                                @elseif ($post->status === 'published')<span class="gx-badge">Programmé {{ $post->published_at?->format('d/m/Y') }}</span>
                                @else<span class="gx-badge gx-badge-draft">Brouillon</span>@endif
                            </td>
                            <td>{{ $post->category_label ?? '—' }}</td>
                            <td>{{ $post->views_count }}</td>
                            <td><small>{{ $post->updated_at?->diffForHumans() }}</small></td>
                            <td style="white-space:nowrap;text-align:right">
                                @if ($post->isPublished())
                                    <a class="gx-btn gx-btn-light gx-btn-sm" href="{{ route('individuals.post', [$me->username, $post->slug]) }}" target="_blank" rel="noopener" title="Voir"><i class="fas fa-external-link-alt"></i></a>
                                @endif
                                <a class="gx-btn gx-btn-light gx-btn-sm" href="{{ route('app.blogs.preview', $post->id) }}" target="_blank" rel="noopener" title="Aperçu"><i class="fas fa-eye"></i></a>
                                <a class="gx-btn gx-btn-light gx-btn-sm" href="{{ route('app.blogs.edit', $post->id) }}" title="Modifier"><i class="fas fa-pen"></i></a>
                                <form method="POST" action="{{ route('app.blogs.destroy', $post->id) }}" style="display:inline" data-confirm="Supprimer définitivement cet article ?">
                                    @csrf @method('DELETE')<button class="gx-btn gx-btn-danger gx-btn-sm" title="Supprimer"><i class="fas fa-trash"></i></button>
                                </form>
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            {{ $posts->links('individuals::partials.pagination') }}
        @else
            <div class="gx-empty"><i class="fas fa-feather-alt"></i>Aucun article pour l'instant.<br><br>
                <a class="gx-btn gx-btn-primary" href="{{ route('app.blogs.create') }}">Écrire mon premier article</a></div>
        @endif
    </div>
@endsection
