<?php

namespace Vendor\Individuals\Models;

use Illuminate\Database\Eloquent\Model;

/** Message laissé via le formulaire de contact d'un profil public. */
class ContactMessage extends Model
{
    protected $table = 'individual_contact_messages';

    protected $fillable = ['sender_name', 'sender_email', 'subject', 'message'];

    protected $casts = ['read_at' => 'datetime'];
}
