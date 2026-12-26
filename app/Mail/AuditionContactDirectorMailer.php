<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * A message from the "Contact the director" form on the audition page.
 * Goes to the director; replies go to the sender.
 *
 * $data: show_name, name, email, subject, body_text (plain text; not
 * "message", which Laravel sets to the mail message in every mail view).
 */
class AuditionContactDirectorMailer extends TemplatedMailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public array $data,
    ) {}

    /** Replies go to the person who sent it (see TemplatedMailable::submitter()). */
    protected function submitter(): ?array
    {
        return [$this->data['email'], $this->data['name']];
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            from: new Address(
                config('mail.audition_from.address'),
                config('mail.audition_from.name')
            ),
            subject: "[{$this->data['show_name']} auditions] {$this->data['subject']}",
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'audition-contact-director',
            with: $this->data,
        );
    }

    public function attachments(): array
    {
        return [];
    }
}
