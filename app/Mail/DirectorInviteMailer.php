<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * A production-team member's link to the director page, sent by an admin
 * from Production Team Access (ShowAccessGrantController::sendLink()). Never
 * CC'd anywhere: the link signs someone in.
 *
 * $data: name, show_name, link, days.
 */
class DirectorInviteMailer extends TemplatedMailable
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
            subject: 'Your ACT director page link for ' . $this->data['show_name'],
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'director-invite',
            with: $this->data,
        );
    }

    public function attachments(): array
    {
        return [];
    }
}
