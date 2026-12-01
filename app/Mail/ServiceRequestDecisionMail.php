<?php
// app/Mail/ServiceRequestDecisionMail.php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Room Change / Stay Extension request approved or rejected.
 *
 * Takes plain values (not models) so the queued mail still works when the
 * request's invoice was removed with a rejection.
 *
 * @property array{
 *   type: string, decision: string, name: string, reference: string,
 *   rows: array<string,string>, notes: ?string
 * } $details
 */
class ServiceRequestDecisionMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(public array $details) {}

    public function envelope(): Envelope
    {
        $what = $this->details['type'] ?? 'Request';
        $verb = ($this->details['decision'] ?? '') === 'approved' ? 'Approved' : 'Rejected';

        return new Envelope(
            subject: "{$what} Request {$verb} — JLM Cozy Cabin",
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.service-request-decision',
        );
    }
}
