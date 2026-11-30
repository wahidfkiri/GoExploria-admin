@extends('individuals::emails.layout')

@section('content')
    <h1 style="font-size:20px;color:#1a2942;margin:0 0 12px">Bonjour {{ $name }},</h1>
    <p>Merci de rejoindre Go Exploria. Confirmez votre adresse e-mail pour activer votre espace personnel :</p>
    <p style="text-align:center;margin:26px 0">
        <a href="{{ $url }}" style="background:#d4af37;color:#1a2942;font-weight:700;text-decoration:none;padding:13px 26px;border-radius:10px;display:inline-block">Confirmer mon adresse</a>
    </p>
    <p style="font-size:13px;color:#5b6b82">Ce lien est valable {{ $minutes }} minutes. Si vous n'êtes pas à l'origine de cette inscription, ignorez simplement cet e-mail.</p>
    <p style="font-size:12px;color:#8a97ab;word-break:break-all">Le bouton ne fonctionne pas ? Copiez ce lien : {{ $url }}</p>
@endsection
