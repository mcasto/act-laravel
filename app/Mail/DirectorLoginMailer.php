<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * "Sign in to the ACT director page" — one button that approves the sign-in
 * waiting on the device that asked (DirectorEmailLoginController). Never CC'd
 * anywhere: the link signs someone in.
 *
 * $data: name, device_name, link, minutes.
 */
class DirectorLoginMailer extends TemplatedMailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public array $data,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            from: new Address(
                config('mail.contact_from.address'),
                config('mail.contact_from.name')
            ),
            subject: 'Sign in to the ACT director page',
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'director-login',
            with: $this->data,
        );
    }

    public function attachments(): array
    {
        return [];
    }
}
