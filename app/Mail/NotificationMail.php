<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Correo automático al paciente. Se envía desde SendNotificationEmail (que ya corre en cola),
 * por eso no implementa ShouldQueue: así no se encola dos veces.
 */
class NotificationMail extends Mailable
{
    public function __construct(
        public string $subjectLine,
        public string $body,
        public string $clinicName,
        public ?string $fromAddress = null,
        public ?string $fromName = null,
        public ?string $replyToAddress = null,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            from: filled($this->fromAddress) ? new Address($this->fromAddress, $this->fromName ?: $this->clinicName) : null,
            replyTo: filled($this->replyToAddress) ? [new Address($this->replyToAddress, $this->clinicName)] : [],
            subject: $this->subjectLine,
        );
    }

    public function content(): Content
    {
        return new Content(view: 'emails.notification');
    }
}
