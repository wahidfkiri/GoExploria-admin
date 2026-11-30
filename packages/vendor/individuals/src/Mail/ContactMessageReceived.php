<?php

namespace Vendor\Individuals\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Vendor\Individuals\Models\ContactMessage;

/**
 * Prévient le membre qu'un visiteur lui a écrit. L'adresse du membre n'est
 * jamais montrée au visiteur ; le membre choisit lui-même de répondre.
 */
class ContactMessageReceived extends Mailable
{
    use Queueable;

    public function __construct(public ContactMessage $contact, public string $recipientName)
    {
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Nouveau message sur votre profil Go Exploria',
            replyTo: [new Address($this->contact->sender_email, $this->contact->sender_name)],
        );
    }

    public function content(): Content
    {
        return new Content(view: 'individuals::emails.contact', with: [
            'contact' => $this->contact,
            'name' => $this->recipientName,
            'inboxUrl' => route('app.messages.index'),
        ]);
    }
}
