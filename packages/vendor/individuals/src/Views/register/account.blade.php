@extends('individuals::layouts.auth')

@section('title', 'Créer votre compte — Go Exploria')

@section('step')
    <h2>{{ $user ? 'Vos informations de compte' : 'Créez votre compte' }}</h2>
    <p class="sub">{{ $user ? 'Vérifiez ou modifiez vos informations, puis continuez.' : 'Gratuit, en quelques minutes. Vous pourrez tout modifier plus tard.' }}</p>

    @unless ($user)
        <a class="gx-google" href="{{ route('auth.google', ['intent' => 'register']) }}">
            <svg width="18" height="18" viewBox="0 0 48 48" aria-hidden="true"><path fill="#FFC107" d="M43.6 20.5H42V20H24v8h11.3C33.7 32.7 29.2 36 24 36c-6.6 0-12-5.4-12-12s5.4-12 12-12c3.1 0 5.8 1.2 7.9 3.1l5.7-5.7C34 6.1 29.3 4 24 4 12.9 4 4 12.9 4 24s8.9 20 20 20 20-8.9 20-20c0-1.3-.1-2.4-.4-3.5z"/><path fill="#FF3D00" d="M6.3 14.7l6.6 4.8C14.7 15.1 19 12 24 12c3.1 0 5.8 1.2 7.9 3.1l5.7-5.7C34 6.1 29.3 4 24 4 16.3 4 9.7 8.3 6.3 14.7z"/><path fill="#4CAF50" d="M24 44c5.2 0 9.9-2 13.4-5.2l-6.2-5.2C29.2 35.1 26.7 36 24 36c-5.2 0-9.6-3.3-11.3-8l-6.5 5C9.5 39.6 16.2 44 24 44z"/><path fill="#1976D2" d="M43.6 20.5H42V20H24v8h11.3c-.8 2.2-2.2 4.2-4.1 5.6l6.2 5.2C37 39.2 44 34 44 24c0-1.3-.1-2.4-.4-3.5z"/></svg>
            Continuer avec Google
        </a>
        <div class="gx-divider">ou avec votre e-mail</div>
    @endunless

    <form method="POST" action="{{ $user ? route('individuals.register.save', 1) : route('individuals.register.store') }}" novalidate data-gx-validate>
        @csrf
        <div class="gx-row">
            <div class="gx-field">
                <label class="gx-label" for="first_name">Prénom</label>
                <input class="gx-input @error('first_name') is-invalid @enderror" id="first_name" name="first_name" autocomplete="given-name" required maxlength="80"
                       value="{{ old('first_name', $profile->first_name ?? '') }}">
                @error('first_name')<div class="gx-error">{{ $message }}</div>@enderror
            </div>
            <div class="gx-field">
                <label class="gx-label" for="last_name">Nom</label>
                <input class="gx-input @error('last_name') is-invalid @enderror" id="last_name" name="last_name" autocomplete="family-name" required maxlength="80"
                       value="{{ old('last_name', $profile->last_name ?? '') }}">
                @error('last_name')<div class="gx-error">{{ $message }}</div>@enderror
            </div>
        </div>

        <div class="gx-field">
            <label class="gx-label" for="email">Adresse e-mail</label>
            <input class="gx-input @error('email') is-invalid @enderror" type="email" id="email" name="email" autocomplete="email" required
                   value="{{ old('email', $user->email ?? '') }}" @if($user && $user->google_id) readonly @endif>
            @if ($user && $user->google_id)<div class="gx-hint"><i class="fab fa-google"></i> Adresse fournie par Google.</div>@endif
            @error('email')<div class="gx-error">{{ $message }}</div>@enderror
        </div>

        @if (! $user || $profile->has_password)
            <div class="gx-row">
                <div class="gx-field">
                    <label class="gx-label" for="password">Mot de passe @if($user)<small>(laisser vide pour ne pas changer)</small>@endif</label>
                    <input class="gx-input @error('password') is-invalid @enderror" type="password" id="password" name="password" autocomplete="new-password" minlength="8" @unless($user) required @endunless>
                    <div class="gx-hint">8 caractères minimum, avec lettres et chiffres.</div>
                    @error('password')<div class="gx-error">{{ $message }}</div>@enderror
                </div>
                <div class="gx-field">
                    <label class="gx-label" for="password_confirmation">Confirmer le mot de passe</label>
                    <input class="gx-input" type="password" id="password_confirmation" name="password_confirmation" autocomplete="new-password" @unless($user) required @endunless>
                </div>
            </div>
        @endif

        <div class="gx-actions">
            <span></span>
            <button class="gx-btn gx-btn-primary" type="submit">Continuer <i class="fas fa-arrow-right"></i></button>
        </div>
    </form>
@endsection

@push('scripts')
    @include('individuals::partials.validate-script')
@endpush
