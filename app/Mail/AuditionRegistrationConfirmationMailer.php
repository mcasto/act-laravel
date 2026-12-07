<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Sent to someone who registers to audition on the audition page
 * (AuditionRegistrationController::register()): when and where, plus the
 * scripts/sides links. Replies go to the director.
 *
 * $data: first_name, show_name, sessions/callbacks [{date, time, note}],
 * location (lines), files [{name, url}], page_url, director_name, director_email.
 */
class AuditionRegistrationConfirmationMailer extends TemplatedMailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public array $data,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            from: new Address(
                config('mail.audition_from.address'),
                config('mail.audition_from.name')
            ),
            replyTo: array_filter([
                filled($this->data['director_email'] ?? null)
                    ? new Address($this->data['director_email'], $this->data['director_name'] ?? null)
                    : null,
            ]),
            subject: "You're registered to audition for {$this->data['show_name']}",
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'audition-registration-confirmation',
            with: $this->data,
        );
    }

    public function attachments(): array
    {
        return [];
    }
}
