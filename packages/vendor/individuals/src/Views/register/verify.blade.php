@extends('individuals::layouts.auth')

@section('title', 'Vérifiez votre e-mail — Go Exploria')

@section('step')
    <div class="gx-welcome">
        <div class="seal" style="background:#eaf2ff;color:#1a73e8;box-shadow:none"><i class="fas fa-envelope-open-text"></i></div>
        <h2>Vérifiez votre adresse e-mail</h2>
        <p class="sub" style="max-width:30rem;margin:0 auto 1.2rem">
            Nous avons envoyé un lien de confirmation à <strong>{{ $user->email }}</strong>.
            Cliquez dessus pour activer votre espace. Le lien est valable {{ config('individuals.verification_expire') }} minutes.
        </p>

        <form method="POST" action="{{ route('individuals.verify.resend') }}" style="display:inline">
            @csrf
            <button class="gx-btn gx-btn-primary" type="submit"><i class="fas fa-paper-plane"></i> Renvoyer le lien</button>
        </form>
        <a class="gx-btn gx-btn-light" href="{{ route('individuals.register.step', 1) }}"><i class="fas fa-pen"></i> Corriger mon adresse</a>

        <p class="gx-hint" style="margin-top:1.4rem">Rien reçu ? Vérifiez vos courriers indésirables. Vous pouvez demander un nouveau lien 3 fois toutes les 10 minutes.</p>
    </div>
@endsection
