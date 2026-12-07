<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Tells the director someone registered to audition (or updated their
 * registration). Replies go to the registrant.
 *
 * $data: show_name, name, email, phone, updated (bool), total, director_url.
 */
class AuditionRegistrationNoticeMailer extends TemplatedMailable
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
            subject: ($this->data['updated'] ? 'Updated audition registration: ' : 'New audition registration: ') . $this->data['name'],
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'audition-registration-notice',
            with: $this->data,
        );
    }

    public function attachments(): array
    {
        return [];
    }
}
