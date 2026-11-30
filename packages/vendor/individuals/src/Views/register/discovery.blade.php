@extends('individuals::layouts.auth')

@section('title', 'Comment nous avez-vous connus ? — Inscription Go Exploria')

@section('step')
    <h2>Comment avez-vous connu Go Exploria ?</h2>
    <p class="sub">Votre réponse nous aide à mieux faire connaître la plateforme.</p>

    @php $courant = old('discovery_source', $profile->discovery_source); @endphp
    <form method="POST" action="{{ route('individuals.register.save', 4) }}" novalidate data-gx-validate>
        @csrf
        <div class="gx-choice" data-group="discovery_source" role="radiogroup" aria-label="Source de découverte">
            @foreach ($sources as $key => $label)
                <label>
                    <input type="radio" name="discovery_source" value="{{ $key }}" required @checked($courant === $key)>
                    <span class="gx-choice-body"><strong style="font-size:.88rem">{{ $label }}</strong></span>
                </label>
            @endforeach
        </div>
        @error('discovery_source')<div class="gx-error">{{ $message }}</div>@enderror

        <div class="gx-field" id="otherWrap" style="margin-top:1rem;{{ $courant === 'other' ? '' : 'display:none' }}">
            <label class="gx-label" for="discovery_other">Précisez</label>
            <input class="gx-input @error('discovery_other') is-invalid @enderror" id="discovery_other" name="discovery_other" maxlength="160"
                   value="{{ old('discovery_other', $profile->discovery_other) }}" @if($courant === 'other') required @endif>
            @error('discovery_other')<div class="gx-error">{{ $message }}</div>@enderror
        </div>

        <div class="gx-actions">
            <a class="gx-btn gx-btn-light" href="{{ route('individuals.register.step', 3) }}"><i class="fas fa-arrow-left"></i> Retour</a>
            <button class="gx-btn gx-btn-primary" type="submit">Continuer <i class="fas fa-arrow-right"></i></button>
        </div>
    </form>
@endsection

@push('scripts')
    @include('individuals::partials.validate-script')
    <script>
    document.querySelectorAll('input[name=discovery_source]').forEach(function (r) {
        r.addEventListener('change', function () {
            var autre = this.value === 'other', champ = document.getElementById('discovery_other');
            document.getElementById('otherWrap').style.display = autre ? '' : 'none';
            champ.required = autre;
            if (autre) champ.focus();
        });
    });
    </script>
@endpush
