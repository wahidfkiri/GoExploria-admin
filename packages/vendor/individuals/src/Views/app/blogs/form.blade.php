@extends('individuals::layouts.app')

@section('title', ($post->exists ? 'Modifier l\'article' : 'Nouvel article') . ' — Go Exploria')
@section('page_title', $post->exists ? 'Modifier l\'article' : 'Nouvel article')
@section('page_actions')
    @if ($post->exists)
        <a class="gx-btn gx-btn-light gx-btn-sm" href="{{ route('app.blogs.preview', $post->id) }}" target="_blank" rel="noopener"><i class="fas fa-eye"></i> Aperçu</a>
    @endif
    <a class="gx-btn gx-btn-light gx-btn-sm" href="{{ route('app.blogs.index') }}"><i class="fas fa-arrow-left"></i> Mes articles</a>
@endsection

@section('content')
<form method="POST" enctype="multipart/form-data" id="postForm"
      action="{{ $post->exists ? route('app.blogs.update', $post->id) : route('app.blogs.store') }}">
    @csrf
    @if ($post->exists) @method('PUT') @endif

    <div class="gx-grid gx-grid-2">
        <div>
            <div class="gx-card" style="margin-bottom:1.2rem">
                <div class="gx-field">
                    <label class="gx-label" for="title">Titre</label>
                    <input class="gx-input @error('title') is-invalid @enderror" id="title" name="title" required maxlength="200" style="font-size:1.15rem;font-weight:700" value="{{ old('title', $post->title) }}">
                    @error('title')<div class="gx-error">{{ $message }}</div>@enderror
                </div>
                <div class="gx-field">
                    <label class="gx-label" for="excerpt">Description courte</label>
                    <textarea class="gx-textarea @error('excerpt') is-invalid @enderror" id="excerpt" name="excerpt" maxlength="500" rows="2" style="min-height:70px">{{ old('excerpt', $post->excerpt) }}</textarea>
                    @error('excerpt')<div class="gx-error">{{ $message }}</div>@enderror
                </div>
                <span class="gx-label">Contenu</span>
                @include('individuals::partials.editor', ['name' => 'content', 'value' => old('content', $post->content)])
                @error('content')<div class="gx-error">{{ $message }}</div>@enderror
            </div>

            <div class="gx-card">
                <div class="gx-card-head"><h2>Référencement (SEO)</h2></div>
                <div class="gx-field">
                    <label class="gx-label" for="seo_title">Titre SEO <small>(70 caractères max)</small></label>
                    <input class="gx-input" id="seo_title" name="seo_title" maxlength="70" value="{{ old('seo_title', $post->seo_title) }}" placeholder="{{ $post->title ?: 'Par défaut : le titre' }}">
                </div>
                <div class="gx-field">
                    <label class="gx-label" for="seo_description">Description SEO <small>(170 caractères max)</small></label>
                    <textarea class="gx-textarea" id="seo_description" name="seo_description" maxlength="170" rows="2" style="min-height:70px">{{ old('seo_description', $post->seo_description) }}</textarea>
                </div>
            </div>
        </div>

        <div>
            <div class="gx-card" style="margin-bottom:1.2rem">
                <div class="gx-card-head"><h2>Publication</h2></div>
                <div class="gx-field">
                    <span class="gx-label">Statut</span>
                    <label class="gx-check"><input type="radio" name="status" value="draft" @checked(old('status', $post->status) !== 'published')> <span>Brouillon</span></label>
                    <label class="gx-check" style="margin-top:.4rem"><input type="radio" name="status" value="published" @checked(old('status', $post->status) === 'published')> <span>Publié</span></label>
                </div>
                <div class="gx-field">
                    <label class="gx-label" for="published_at">Date de publication <small>(future = programmé)</small></label>
                    <input class="gx-input" type="datetime-local" id="published_at" name="published_at" value="{{ old('published_at', $post->published_at?->format('Y-m-d\TH:i')) }}">
                    @error('published_at')<div class="gx-error">{{ $message }}</div>@enderror
                </div>
                <button class="gx-btn gx-btn-primary gx-btn-block" type="submit"><i class="fas fa-save"></i> Enregistrer</button>
            </div>

            <div class="gx-card" style="margin-bottom:1.2rem">
                <div class="gx-card-head"><h2>Classement</h2></div>
                <div class="gx-field">
                    <label class="gx-label" for="category">Catégorie</label>
                    <select class="gx-select" id="category" name="category">
                        <option value="">—</option>
                        @foreach ($categories as $key => $label)
                            <option value="{{ $key }}" @selected(old('category', $post->category) === $key)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="gx-field">
                    <label class="gx-label" for="tags">Étiquettes <small>(séparées par des virgules)</small></label>
                    @php $tagsVal = old('tags', $post->tags ?? []); @endphp
                    <input class="gx-input" id="tags" name="tags" value="{{ is_array($tagsVal) ? implode(', ', $tagsVal) : $tagsVal }}" placeholder="québec, randonnée, automne">
                    @error('tags')<div class="gx-error">{{ $message }}</div>@enderror
                </div>
            </div>

            <div class="gx-card">
                <div class="gx-card-head"><h2>Image à la une</h2></div>
                <div id="fiPrev" style="aspect-ratio:16/9;border-radius:12px;background:#e2e8f1 center/cover;margin-bottom:.6rem;{{ $post->featured_image_url ? "background-image:url('".$post->featured_image_url."')" : '' }}"></div>
                <input class="gx-input" style="padding:.4em" type="file" name="featured_image" id="fiIn" accept="image/jpeg,image/png,image/webp">
                @error('featured_image')<div class="gx-error">{{ $message }}</div>@enderror
                @if ($post->featured_image)
                    <label class="gx-check" style="margin-top:.6rem"><input type="checkbox" name="remove_featured_image" value="1"> <span>Retirer l'image</span></label>
                @endif
            </div>
        </div>
    </div>
</form>
@endsection

@push('scripts')
<script>
document.getElementById('fiIn').addEventListener('change', function () {
    if (this.files[0]) document.getElementById('fiPrev').style.backgroundImage = 'url(' + URL.createObjectURL(this.files[0]) + ')';
});
</script>
@endpush
