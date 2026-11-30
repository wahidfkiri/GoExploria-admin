@extends('individuals::layouts.app')

@section('title', ($video->exists ? 'Modifier la vidéo' : 'Ajouter une vidéo') . ' — Go Exploria')
@section('page_title', $video->exists ? 'Modifier la vidéo' : 'Ajouter une vidéo')
@section('page_actions')
    <a class="gx-btn gx-btn-light gx-btn-sm" href="{{ route('app.videos.index') }}"><i class="fas fa-arrow-left"></i> Mes vidéos</a>
@endsection

@section('content')
@php $source = old('source', $video->exists && ! $video->isExternalVideo() ? 'file' : 'link'); @endphp
<form method="POST" enctype="multipart/form-data" action="{{ $video->exists ? route('app.videos.update', $video->id) : route('app.videos.store') }}">
    @csrf
    @if ($video->exists) @method('PUT') @endif
    <div class="gx-grid gx-grid-2">
        <div class="gx-card">
            <div class="gx-field">
                <span class="gx-label">Source</span>
                <div class="gx-tabs" style="margin:0">
                    <label class="gx-check"><input type="radio" name="source" value="link" @checked($source === 'link')> <span>Lien YouTube / Vimeo</span></label>
                    <label class="gx-check"><input type="radio" name="source" value="file" @checked($source === 'file')> <span>Fichier vidéo</span></label>
                </div>
            </div>
            <div class="gx-field" data-src="link">
                <label class="gx-label" for="video_url">Lien de la vidéo</label>
                <input class="gx-input @error('video_url') is-invalid @enderror" type="url" id="video_url" name="video_url" placeholder="https://www.youtube.com/watch?v=…" value="{{ old('video_url', $video->video_url) }}">
                @error('video_url')<div class="gx-error">{{ $message }}</div>@enderror
            </div>
            <div class="gx-field" data-src="file">
                <label class="gx-label" for="video_file">Fichier @if($video->exists && ! $video->isExternalVideo())<small>(laisser vide pour garder l'actuel)</small>@endif</label>
                <input class="gx-input" style="padding:.4em" type="file" id="video_file" name="video_file" accept="video/mp4,video/webm,video/quicktime">
                <div class="gx-hint">MP4, WebM ou MOV — {{ round(config('individuals.limits.video_kb') / 1024) }} Mo max.</div>
                @error('video_file')<div class="gx-error">{{ $message }}</div>@enderror
            </div>
            <div class="gx-field">
                <label class="gx-label" for="title">Titre</label>
                <input class="gx-input @error('title') is-invalid @enderror" id="title" name="title" required maxlength="160" value="{{ old('title', $video->title) }}">
                @error('title')<div class="gx-error">{{ $message }}</div>@enderror
            </div>
            <div class="gx-field">
                <label class="gx-label" for="description">Description</label>
                <textarea class="gx-textarea" id="description" name="description" maxlength="2000">{{ old('description', $video->description) }}</textarea>
            </div>
            @if ($video->exists)
                <div class="gx-video" style="margin-top:.5rem">
                    @if ($video->embed_url)
                        <iframe src="{{ $video->embed_url }}" title="{{ $video->display_title }}" allow="accelerometer; encrypted-media; picture-in-picture; fullscreen" loading="lazy"></iframe>
                    @elseif ($video->file_url)
                        <video src="{{ $video->file_url }}" controls preload="metadata" @if($video->thumbnail_url) poster="{{ $video->thumbnail_url }}" @endif></video>
                    @endif
                </div>
            @endif
        </div>

        <div class="gx-card">
            <div class="gx-field">
                <label class="gx-label" for="status">Statut</label>
                <select class="gx-select" id="status" name="status">
                    <option value="published" @selected(old('status', $video->status) === 'published')>Publiée</option>
                    <option value="draft" @selected(old('status', $video->status) === 'draft')>Brouillon</option>
                </select>
            </div>
            <div class="gx-field">
                <input type="hidden" name="is_public" value="0">
                <label class="gx-check"><input type="checkbox" name="is_public" value="1" @checked(old('is_public', $video->is_public ?? true))> <span>Visible publiquement</span></label>
            </div>
            <div class="gx-field">
                <label class="gx-label" for="collection_id">Album</label>
                <select class="gx-select" id="collection_id" name="collection_id">
                    <option value="">Aucun</option>
                    @foreach ($collections as $c)<option value="{{ $c->id }}" @selected((string) old('collection_id', $video->collection_id) === (string) $c->id)>{{ $c->name }}</option>@endforeach
                </select>
            </div>
            <div class="gx-field">
                <label class="gx-label" for="thumbnail">Miniature <small>(facultatif)</small></label>
                @if ($video->thumbnail_url)<img src="{{ $video->thumbnail_url }}" alt="" style="border-radius:10px;margin-bottom:.4rem">@endif
                <input class="gx-input" style="padding:.4em" type="file" id="thumbnail" name="thumbnail" accept="image/jpeg,image/png,image/webp">
                @error('thumbnail')<div class="gx-error">{{ $message }}</div>@enderror
            </div>
            <button class="gx-btn gx-btn-primary gx-btn-block" type="submit"><i class="fas fa-save"></i> Enregistrer</button>
        </div>
    </div>
</form>
@endsection

@push('scripts')
<script>
(function () {
    var maj = function () {
        var v = (document.querySelector('input[name=source]:checked') || {}).value;
        document.querySelectorAll('[data-src]').forEach(function (b) { b.style.display = b.dataset.src === v ? '' : 'none'; });
    };
    document.querySelectorAll('input[name=source]').forEach(function (r) { r.addEventListener('change', maj); });
    maj();
})();
</script>
@endpush
