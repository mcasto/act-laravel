<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * A director's (or admin's) message to audition registrants, from the director
 * page or the admin Auditions page. One per registrant ("Hello [first
 * name],"), not a BCC blast; not CC'd to the admin address, same as class
 * messages. Replies go to the director.
 *
 * $data: subject, body (sanitized by App\Helpers\EmailHtml), name, show_name,
 * director_name, director_email.
 */
class AuditionMessageMailer extends TemplatedMailable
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
            subject: $this->data['subject'],
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'audition-message',
            with: $this->data,
        );
    }

    public function attachments(): array
    {
        return [];
    }
}
