<?php

namespace Vendor\Individuals\Mail;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class VerifyIndividualEmail extends Mailable
{
    use Queueable;

    public function __construct(public User $user, public string $url)
    {
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Confirmez votre adresse e-mail — Go Exploria');
    }

    public function content(): Content
    {
        return new Content(view: 'individuals::emails.verify', with: [
            'name' => $this->user->name,
            'url' => $this->url,
            'minutes' => config('individuals.verification_expire', 60),
        ]);
    }
}
