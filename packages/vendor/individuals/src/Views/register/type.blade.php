@extends('individuals::layouts.auth')

@section('title', 'Type de compte — Inscription Go Exploria')

@section('step')
    <h2>Quel type de compte ?</h2>
    <p class="sub">Les autres types de compte arrivent bientôt. Votre compte pourra évoluer plus tard.</p>

    <form method="POST" action="{{ route('individuals.register.save', 3) }}" novalidate data-gx-validate>
        @csrf
        <div class="gx-choice" data-group="account_type" role="radiogroup" aria-label="Type de compte">
            @foreach ($types as $key => $type)
                <label class="{{ $type['available'] ? '' : 'is-disabled' }}">
                    <input type="radio" name="account_type" value="{{ $key }}" required
                           @checked(old('account_type', 'individual') === $key) @disabled(! $type['available'])>
                    <span class="ic"><i class="fas {{ $type['icon'] }}"></i></span>
                    <span class="gx-choice-body">
                        <strong>{{ $type['label'] }}</strong>
                        <small>{{ $type['description'] }}</small>
                    </span>
                    @unless ($type['available'])<span class="gx-soon">Bientôt</span>@endunless
                </label>
            @endforeach
        </div>
        @error('account_type')<div class="gx-error">{{ $message }}</div>@enderror

        <div class="gx-actions">
            <a class="gx-btn gx-btn-light" href="{{ route('individuals.register.step', 2) }}"><i class="fas fa-arrow-left"></i> Retour</a>
            <button class="gx-btn gx-btn-primary" type="submit">Continuer <i class="fas fa-arrow-right"></i></button>
        </div>
    </form>
@endsection

@push('scripts')
    @include('individuals::partials.validate-script')
@endpush
