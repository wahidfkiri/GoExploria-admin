@extends('individuals::layouts.app')

@section('title', 'Messages — Go Exploria')
@section('page_title', 'Messages')

@section('content')
    <div class="gx-alert gx-alert-info"><i class="fas fa-user-shield"></i>
        <span>Les visiteurs vous écrivent depuis votre profil sans voir votre adresse e-mail. Répondre par e-mail leur communique votre adresse.</span></div>

    @forelse ($messages as $msg)
        <div class="gx-card" style="margin-bottom:1rem;{{ $msg->read_at ? '' : 'border-left:4px solid #d4af37' }}">
            <div class="gx-card-head" style="margin-bottom:.5rem">
                <div>
                    <strong>{{ $msg->sender_name }}</strong>
                    @unless ($msg->read_at)<span class="gx-badge gx-badge-draft">Nouveau</span>@endunless
                    <div class="gx-hint" style="margin:0">{{ $msg->created_at->translatedFormat('d F Y à H:i') }}@if($msg->subject) · {{ $msg->subject }}@endif</div>
                </div>
                <div style="display:flex;gap:.4rem">
                    <a class="gx-btn gx-btn-primary gx-btn-sm" href="mailto:{{ $msg->sender_email }}?subject={{ rawurlencode('Re: ' . ($msg->subject ?: 'Votre message sur Go Exploria')) }}"><i class="fas fa-reply"></i> Répondre</a>
                    @unless ($msg->read_at)
                        <form method="POST" action="{{ route('app.messages.read', $msg->id) }}">@csrf<button class="gx-btn gx-btn-light gx-btn-sm">Marquer lu</button></form>
                    @endunless
                    <form method="POST" action="{{ route('app.messages.destroy', $msg->id) }}" data-confirm="Supprimer ce message ?">@csrf @method('DELETE')<button class="gx-btn gx-btn-danger gx-btn-sm"><i class="fas fa-trash"></i></button></form>
                </div>
            </div>
            <div style="white-space:pre-line">{{ $msg->message }}</div>
        </div>
    @empty
        <div class="gx-card gx-empty"><i class="fas fa-inbox"></i>Aucun message pour l'instant.</div>
    @endforelse
    {{ $messages->links('individuals::partials.pagination') }}
@endsection
