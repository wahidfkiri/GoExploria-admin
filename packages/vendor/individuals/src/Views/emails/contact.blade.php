@extends('individuals::emails.layout')

@section('content')
    <h1 style="font-size:20px;color:#1a2942;margin:0 0 12px">Bonjour {{ $name }},</h1>
    <p><strong>{{ $contact->sender_name }}</strong> vous a écrit depuis votre profil Go Exploria.</p>
    @if ($contact->subject)<p><strong>Sujet :</strong> {{ $contact->subject }}</p>@endif
    <div style="background:#f4f7fb;border-left:4px solid #d4af37;padding:12px 16px;border-radius:0 8px 8px 0;white-space:pre-line">{{ $contact->message }}</div>
    <p style="margin-top:18px">Répondre à cet e-mail écrit directement à {{ $contact->sender_name }} : votre adresse ne lui a pas été communiquée jusque-là.</p>
    <p><a href="{{ $inboxUrl }}" style="color:#1a73e8">Voir mes messages</a></p>
@endsection
