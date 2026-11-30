@extends('individuals::layouts.auth')

@section('title', 'Votre profil — Inscription Go Exploria')

@section('step')
    <h2>Parlez-nous de vous</h2>
    <p class="sub">Ces informations apparaîtront sur votre profil public. Seuls le pays et la ville sont obligatoires.</p>

    <form method="POST" action="{{ route('individuals.register.save', 2) }}" enctype="multipart/form-data" novalidate data-gx-validate>
        @csrf
        <div class="gx-field">
            <span class="gx-label">Photo de profil <small>(facultatif)</small></span>
            <div class="gx-avatar-pick">
                <div class="gx-avatar-prev" id="avatarPrev" @if($profile->avatar_url) style="background-image:url('{{ $profile->avatar_url }}')" @endif>
                    @unless($profile->avatar_url){{ $profile->initials }}@endunless
                </div>
                <div>
                    <label class="gx-btn gx-btn-light gx-btn-sm" for="avatar"><i class="fas fa-camera"></i> Choisir une photo</label>
                    <input class="gx-sr" type="file" id="avatar" name="avatar" accept="image/jpeg,image/png,image/webp">
                    <div class="gx-hint">JPG, PNG ou WebP — 4 Mo max.</div>
                </div>
            </div>
            @error('avatar')<div class="gx-error">{{ $message }}</div>@enderror
        </div>

        <div class="gx-row">
            <div class="gx-field">
                <label class="gx-label" for="country_id">Pays</label>
                <select class="gx-select @error('country_id') is-invalid @enderror" id="country_id" name="country_id" required>
                    <option value="">Choisir…</option>
                    @foreach ($countries as $c)
                        <option value="{{ $c->id }}" @selected((string) old('country_id', $profile->country_id) === (string) $c->id)>{{ $c->name }}</option>
                    @endforeach
                </select>
                @error('country_id')<div class="gx-error">{{ $message }}</div>@enderror
            </div>
            <div class="gx-field">
                <label class="gx-label" for="city">Ville</label>
                <input class="gx-input @error('city') is-invalid @enderror" id="city" name="city" required maxlength="120" autocomplete="address-level2"
                       value="{{ old('city', $profile->city) }}">
                @error('city')<div class="gx-error">{{ $message }}</div>@enderror
            </div>
        </div>

        <div class="gx-field">
            <label class="gx-label" for="bio">Courte présentation <small>(facultatif)</small></label>
            <textarea class="gx-textarea @error('bio') is-invalid @enderror" id="bio" name="bio" maxlength="600"
                      placeholder="Voyageuse passionnée de randonnée, je partage mes découvertes du Québec…">{{ old('bio', $profile->bio) }}</textarea>
            @error('bio')<div class="gx-error">{{ $message }}</div>@enderror
        </div>

        <details @if($profile->website || $errors->has('website') || $errors->has('social.*')) open @endif>
            <summary class="gx-label" style="cursor:pointer">Site web et réseaux sociaux <small>(facultatif)</small></summary>
            <div class="gx-field" style="margin-top:.8rem">
                <label class="gx-label" for="website">Site web ou blog</label>
                <input class="gx-input @error('website') is-invalid @enderror" type="url" id="website" name="website" placeholder="https://"
                       value="{{ old('website', $profile->website) }}">
                @error('website')<div class="gx-error">{{ $message }}</div>@enderror
            </div>
            <div class="gx-row">
                @foreach ($networks as $key => $label)
                    <div class="gx-field">
                        <label class="gx-label" for="social_{{ $key }}">{{ $label }}</label>
                        <input class="gx-input @error('social.'.$key) is-invalid @enderror" type="url" id="social_{{ $key }}" name="social[{{ $key }}]" placeholder="https://"
                               value="{{ old('social.'.$key, $profile->social_links[$key] ?? '') }}">
                        @error('social.'.$key)<div class="gx-error">{{ $message }}</div>@enderror
                    </div>
                @endforeach
            </div>
        </details>

        <div class="gx-actions">
            <a class="gx-btn gx-btn-light" href="{{ route('individuals.register.step', 1) }}"><i class="fas fa-arrow-left"></i> Retour</a>
            <button class="gx-btn gx-btn-primary" type="submit">Continuer <i class="fas fa-arrow-right"></i></button>
        </div>
    </form>
@endsection

@push('scripts')
    @include('individuals::partials.validate-script')
    <script>
    document.getElementById('avatar').addEventListener('change', function () {
        var f = this.files[0], prev = document.getElementById('avatarPrev');
        if (!f) return;
        prev.textContent = '';
        prev.style.backgroundImage = 'url(' + URL.createObjectURL(f) + ')';
    });
    </script>
@endpush
