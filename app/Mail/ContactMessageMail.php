<?php
// app/Mail/ContactMessageMail.php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Landing page "Send us a Message" form → admin inbox.
 * Reply-To is the visitor, so the admin can answer straight from Gmail.
 */
class ContactMessageMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public string $firstName,
        public string $lastName,
        public string $senderEmail,
        public string $body,
    ) {}

    public function envelope(): Envelope
    {
        $name = trim("{$this->firstName} {$this->lastName}");

        return new Envelope(
            replyTo: [new Address($this->senderEmail, $name)],
            subject: "New inquiry from {$name} — JLM Cozy Cabin",
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.contact-message',
            with: [
                'fullName'    => trim("{$this->firstName} {$this->lastName}"),
                'senderEmail' => $this->senderEmail,
                'body'        => $this->body,
                'sentAt'      => now()->timezone(config('app.timezone'))->format('M j, Y g:i A'),
            ],
        );
    }
}
