@extends('individuals::layouts.app')

@section('title', 'Mon profil — Go Exploria')
@section('page_title', 'Mon profil')
@section('page_actions')
    <a class="gx-btn gx-btn-light gx-btn-sm" href="{{ $me->public_url }}" target="_blank" rel="noopener"><i class="fas fa-eye"></i> Aperçu public</a>
@endsection

@section('content')
<div class="gx-grid gx-grid-2">
    <form class="gx-card" method="POST" action="{{ route('app.profile.update') }}" novalidate>
        @csrf @method('PUT')
        <div class="gx-card-head"><h2>Informations personnelles</h2></div>
        <div class="gx-row">
            <div class="gx-field">
                <label class="gx-label" for="first_name">Prénom</label>
                <input class="gx-input @error('first_name') is-invalid @enderror" id="first_name" name="first_name" required maxlength="80" value="{{ old('first_name', $me->first_name) }}">
                @error('first_name')<div class="gx-error">{{ $message }}</div>@enderror
            </div>
            <div class="gx-field">
                <label class="gx-label" for="last_name">Nom</label>
                <input class="gx-input @error('last_name') is-invalid @enderror" id="last_name" name="last_name" required maxlength="80" value="{{ old('last_name', $me->last_name) }}">
                @error('last_name')<div class="gx-error">{{ $message }}</div>@enderror
            </div>
        </div>
        <div class="gx-field">
            <label class="gx-label" for="username">Adresse du profil</label>
            <div style="display:flex;align-items:center;gap:.4rem">
                <span class="gx-hint" style="margin:0;white-space:nowrap">{{ url('/individuals') }}/</span>
                <input class="gx-input @error('username') is-invalid @enderror" id="username" name="username" required minlength="3" maxlength="40" pattern="[a-z0-9]+(-[a-z0-9]+)*" value="{{ old('username', $me->username) }}">
            </div>
            @error('username')<div class="gx-error">{{ $message }}</div>@enderror
        </div>
        <div class="gx-field">
            <label class="gx-label" for="headline">Accroche <small>(une phrase)</small></label>
            <input class="gx-input @error('headline') is-invalid @enderror" id="headline" name="headline" maxlength="160" placeholder="Photographe de voyage et amoureux du Grand Nord" value="{{ old('headline', $me->headline) }}">
            @error('headline')<div class="gx-error">{{ $message }}</div>@enderror
        </div>
        <div class="gx-field">
            <label class="gx-label" for="bio">Biographie</label>
            <textarea class="gx-textarea @error('bio') is-invalid @enderror" id="bio" name="bio" maxlength="2000" rows="6">{{ old('bio', $me->bio) }}</textarea>
            @error('bio')<div class="gx-error">{{ $message }}</div>@enderror
        </div>
        <div class="gx-row">
            <div class="gx-field">
                <label class="gx-label" for="country_id">Pays</label>
                <select class="gx-select @error('country_id') is-invalid @enderror" id="country_id" name="country_id" required>
                    @foreach ($countries as $c)
                        <option value="{{ $c->id }}" @selected((string) old('country_id', $me->country_id) === (string) $c->id)>{{ $c->name }}</option>
                    @endforeach
                </select>
                @error('country_id')<div class="gx-error">{{ $message }}</div>@enderror
            </div>
            <div class="gx-field">
                <label class="gx-label" for="city">Ville</label>
                <input class="gx-input @error('city') is-invalid @enderror" id="city" name="city" required maxlength="120" value="{{ old('city', $me->city) }}">
                @error('city')<div class="gx-error">{{ $message }}</div>@enderror
            </div>
        </div>
        <div class="gx-field">
            <label class="gx-label" for="website">Site web</label>
            <input class="gx-input @error('website') is-invalid @enderror" type="url" id="website" name="website" placeholder="https://" value="{{ old('website', $me->website) }}">
            @error('website')<div class="gx-error">{{ $message }}</div>@enderror
        </div>
        <div class="gx-row">
            @foreach ($networks as $key => $label)
                <div class="gx-field">
                    <label class="gx-label" for="social_{{ $key }}">{{ $label }}</label>
                    <input class="gx-input @error('social.'.$key) is-invalid @enderror" type="url" id="social_{{ $key }}" name="social[{{ $key }}]" placeholder="https://" value="{{ old('social.'.$key, $me->social_links[$key] ?? '') }}">
                    @error('social.'.$key)<div class="gx-error">{{ $message }}</div>@enderror
                </div>
            @endforeach
        </div>
        <div class="gx-field">
            <span class="gx-label">Visibilité du profil</span>
            <label class="gx-check"><input type="radio" name="visibility" value="public" @checked(old('visibility', $me->visibility) === 'public')> <span><strong>Public</strong> — visible dans l'annuaire et les recherches.</span></label>
            <label class="gx-check" style="margin-top:.4rem"><input type="radio" name="visibility" value="private" @checked(old('visibility', $me->visibility) === 'private')> <span><strong>Privé</strong> — seul vous voyez votre page.</span></label>
        </div>
        <button class="gx-btn gx-btn-primary" type="submit"><i class="fas fa-save"></i> Enregistrer</button>
    </form>

    <div class="gx-card" id="photos">
        <div class="gx-card-head"><h2>Photos du profil</h2></div>
        <form method="POST" action="{{ route('app.profile.images') }}" enctype="multipart/form-data">
            @csrf
            <div class="gx-field">
                <span class="gx-label">Photo de profil</span>
                <div class="gx-avatar-pick">
                    <div class="gx-avatar-prev" id="avPrev" @if($me->avatar_url) style="background-image:url('{{ $me->avatar_url }}')" @endif>@unless($me->avatar_url){{ $me->initials }}@endunless</div>
                    <div>
                        <input type="file" name="avatar" id="avatarIn" accept="image/jpeg,image/png,image/webp" class="gx-input" style="padding:.4em">
                        @error('avatar')<div class="gx-error">{{ $message }}</div>@enderror
                    </div>
                </div>
            </div>
            <div class="gx-field">
                <span class="gx-label">Image de couverture <small>(1600 × 500 conseillé)</small></span>
                <div id="cvPrev" style="aspect-ratio:16/5;border-radius:12px;background:#e2e8f1 center/cover;margin-bottom:.5rem;{{ $me->cover_url ? "background-image:url('".$me->cover_url."')" : '' }}"></div>
                <input type="file" name="cover" id="coverIn" accept="image/jpeg,image/png,image/webp" class="gx-input" style="padding:.4em">
                @error('cover')<div class="gx-error">{{ $message }}</div>@enderror
            </div>
            <button class="gx-btn gx-btn-primary gx-btn-block" type="submit"><i class="fas fa-upload"></i> Enregistrer les images</button>
        </form>
        <div style="display:flex;gap:.5rem;margin-top:.8rem;flex-wrap:wrap">
            @if ($me->avatar_path)
                <form method="POST" action="{{ route('app.profile.images.remove', 'avatar') }}" data-confirm="Retirer la photo de profil ?">@csrf @method('DELETE')<button class="gx-btn gx-btn-danger gx-btn-sm">Retirer la photo</button></form>
            @endif
            @if ($me->cover_path)
                <form method="POST" action="{{ route('app.profile.images.remove', 'cover') }}" data-confirm="Retirer la couverture ?">@csrf @method('DELETE')<button class="gx-btn gx-btn-danger gx-btn-sm">Retirer la couverture</button></form>
            @endif
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
[['avatarIn', 'avPrev'], ['coverIn', 'cvPrev']].forEach(function (p) {
    document.getElementById(p[0]).addEventListener('change', function () {
        if (!this.files[0]) return;
        var el = document.getElementById(p[1]);
        el.textContent = '';
        el.style.backgroundImage = 'url(' + URL.createObjectURL(this.files[0]) + ')';
    });
});
</script>
@endpush
