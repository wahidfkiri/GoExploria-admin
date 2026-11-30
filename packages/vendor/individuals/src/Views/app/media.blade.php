@extends('individuals::layouts.app')

@section('title', 'Mes photos — Go Exploria')
@section('page_title', 'Mes photos')

@section('content')
<div class="gx-grid gx-grid-2" style="grid-template-columns:1fr 300px">
    <div>
        <form class="gx-card" style="margin-bottom:1.2rem" method="POST" action="{{ route('app.media.store') }}" enctype="multipart/form-data" id="uploadForm">
            @csrf
            <label class="gx-dropzone" id="drop" for="files">
                <i class="fas fa-cloud-upload-alt" style="font-size:1.8rem;color:#d4af37"></i>
                <div style="font-weight:700;margin-top:.4rem">Glissez vos photos ici ou cliquez pour choisir</div>
                <div class="gx-hint">JPG, PNG, WebP ou GIF — {{ round(config('individuals.limits.image_kb') / 1024) }} Mo max par photo, {{ config('individuals.limits.images_per_upload') }} à la fois. Les données de localisation (EXIF) sont retirées.</div>
                <div id="fileCount" class="gx-hint" style="font-weight:700;color:#1a2942"></div>
            </label>
            <input class="gx-sr" type="file" id="files" name="files[]" multiple accept="image/jpeg,image/png,image/webp,image/gif">
            @error('files')<div class="gx-error">{{ $message }}</div>@enderror
            @error('files.*')<div class="gx-error">{{ $message }}</div>@enderror
            <div class="gx-row" style="margin-top:1rem;align-items:end">
                <div class="gx-field" style="margin:0">
                    <label class="gx-label" for="up_collection">Album</label>
                    <select class="gx-select" id="up_collection" name="collection_id">
                        <option value="">Aucun</option>
                        @foreach ($collections as $c)<option value="{{ $c->id }}" @selected($current === $c->id)>{{ $c->name }}</option>@endforeach
                    </select>
                </div>
                <div style="display:flex;gap:.8rem;align-items:center;justify-content:space-between">
                    <label class="gx-check"><input type="hidden" name="is_public" value="0"><input type="checkbox" name="is_public" value="1" checked> <span>Visible publiquement</span></label>
                    <button class="gx-btn gx-btn-primary" type="submit"><i class="fas fa-upload"></i> Envoyer</button>
                </div>
            </div>
        </form>

        <nav class="gx-tabs">
            <a href="{{ route('app.media.index') }}" class="{{ ! $current && request('collection') !== 'none' ? 'active' : '' }}">Toutes</a>
            <a href="{{ route('app.media.index', ['collection' => 'none']) }}" class="{{ request('collection') === 'none' ? 'active' : '' }}">Sans album</a>
            @foreach ($collections as $c)
                <a href="{{ route('app.media.index', ['collection' => $c->id]) }}" class="{{ $current === $c->id ? 'active' : '' }}">{{ $c->name }} <small>({{ $c->media_count }})</small></a>
            @endforeach
        </nav>

        @if ($media->count())
            <div class="gx-media-grid">
                @foreach ($media as $m)
                    <div class="gx-media">
                        <img src="{{ $m->file_url }}" alt="{{ $m->alt }}" loading="lazy">
                        <div class="flags">
                            @unless ($m->is_public)<span class="gx-badge gx-badge-private"><i class="fas fa-lock"></i></span>@endunless
                            @if ($m->status !== 'published')<span class="gx-badge gx-badge-draft">Brouillon</span>@endif
                        </div>
                        <div class="meta"><span>{{ \Illuminate\Support\Str::limit($m->display_title, 22) }}</span></div>
                        <details>
                            <summary aria-label="Modifier"><i class="fas fa-ellipsis-h"></i></summary>
                            <div>
                                <form method="POST" action="{{ route('app.media.update', $m->id) }}">
                                    @csrf @method('PUT')
                                    <div class="gx-field"><label class="gx-label">Titre</label><input class="gx-input" name="title" maxlength="160" value="{{ $m->title }}"></div>
                                    <div class="gx-field"><label class="gx-label">Description</label><textarea class="gx-textarea" name="description" maxlength="1000" style="min-height:60px">{{ $m->description }}</textarea></div>
                                    <div class="gx-field"><label class="gx-label">Texte alternatif</label><input class="gx-input" name="alt" maxlength="160" value="{{ $m->alt }}"></div>
                                    <div class="gx-field"><label class="gx-label">Album</label>
                                        <select class="gx-select" name="collection_id"><option value="">Aucun</option>
                                            @foreach ($collections as $c)<option value="{{ $c->id }}" @selected($m->collection_id === $c->id)>{{ $c->name }}</option>@endforeach
                                        </select></div>
                                    <div class="gx-field"><label class="gx-label">Statut</label>
                                        <select class="gx-select" name="status"><option value="published" @selected($m->status === 'published')>Publié</option><option value="draft" @selected($m->status !== 'published')>Brouillon</option></select></div>
                                    <input type="hidden" name="is_public" value="0">
                                    <label class="gx-check" style="margin-bottom:.7rem"><input type="checkbox" name="is_public" value="1" @checked($m->is_public)> <span>Visible publiquement</span></label>
                                    <button class="gx-btn gx-btn-primary gx-btn-sm gx-btn-block">Enregistrer</button>
                                </form>
                                <div style="display:flex;gap:.4rem;margin-top:.5rem">
                                    <button type="button" class="gx-btn gx-btn-light gx-btn-sm" style="flex:1" onclick="navigator.clipboard.writeText('{{ $m->file_url }}');this.textContent='Copié'">Copier l'adresse</button>
                                    <form method="POST" action="{{ route('app.media.destroy', $m->id) }}" data-confirm="Supprimer définitivement cette photo ?">@csrf @method('DELETE')<button class="gx-btn gx-btn-danger gx-btn-sm"><i class="fas fa-trash"></i></button></form>
                                </div>
                            </div>
                        </details>
                    </div>
                @endforeach
            </div>
            {{ $media->links('individuals::partials.pagination') }}
        @else
            <div class="gx-card gx-empty"><i class="fas fa-camera-retro"></i>Aucune photo ici pour le moment.</div>
        @endif
    </div>

    <div>
        <div class="gx-card" style="margin-bottom:1.2rem">
            <div class="gx-card-head"><h2>Nouvel album</h2></div>
            <form method="POST" action="{{ route('app.collections.store') }}">
                @csrf
                <div class="gx-field"><label class="gx-label" for="c_name">Nom</label><input class="gx-input" id="c_name" name="name" required maxlength="120"></div>
                <div class="gx-field"><label class="gx-label" for="c_desc">Description</label><textarea class="gx-textarea" id="c_desc" name="description" maxlength="1000" style="min-height:60px"></textarea></div>
                <div class="gx-field"><label class="gx-label" for="c_vis">Visibilité</label>
                    <select class="gx-select" id="c_vis" name="visibility"><option value="public">Public</option><option value="private">Privé (masque son contenu)</option></select></div>
                <button class="gx-btn gx-btn-primary gx-btn-block"><i class="fas fa-folder-plus"></i> Créer l'album</button>
            </form>
        </div>

        @if ($current && ($album = $collections->firstWhere('id', $current)))
            <div class="gx-card">
                <div class="gx-card-head"><h2>Album « {{ $album->name }} »</h2></div>
                <form method="POST" action="{{ route('app.collections.update', $album->id) }}">
                    @csrf @method('PUT')
                    <div class="gx-field"><label class="gx-label">Nom</label><input class="gx-input" name="name" required maxlength="120" value="{{ $album->name }}"></div>
                    <div class="gx-field"><label class="gx-label">Description</label><textarea class="gx-textarea" name="description" maxlength="1000" style="min-height:60px">{{ $album->description }}</textarea></div>
                    <div class="gx-field"><label class="gx-label">Visibilité</label>
                        <select class="gx-select" name="visibility"><option value="public" @selected($album->visibility === 'public')>Public</option><option value="private" @selected($album->visibility === 'private')>Privé</option></select></div>
                    <button class="gx-btn gx-btn-primary gx-btn-block">Enregistrer</button>
                </form>
                <form method="POST" action="{{ route('app.collections.destroy', $album->id) }}" data-confirm="Supprimer l'album ? Les photos sont conservées." style="margin-top:.6rem">
                    @csrf @method('DELETE')<button class="gx-btn gx-btn-danger gx-btn-block gx-btn-sm">Supprimer l'album</button>
                </form>
            </div>
        @endif
    </div>
</div>
@endsection

@push('scripts')
<script>
(function () {
    var drop = document.getElementById('drop'), input = document.getElementById('files'), count = document.getElementById('fileCount');
    var maj = function () { count.textContent = input.files.length ? input.files.length + ' fichier(s) sélectionné(s)' : ''; };
    input.addEventListener('change', maj);
    ['dragenter', 'dragover'].forEach(function (ev) { drop.addEventListener(ev, function (e) { e.preventDefault(); drop.classList.add('drag'); }); });
    ['dragleave', 'drop'].forEach(function (ev) { drop.addEventListener(ev, function (e) { e.preventDefault(); drop.classList.remove('drag'); }); });
    drop.addEventListener('drop', function (e) { input.files = e.dataTransfer.files; maj(); });
})();
</script>
@endpush
