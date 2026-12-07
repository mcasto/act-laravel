<?php

namespace App\Support;

use App\Models\Audition;
use App\Models\AuditionFile;

/**
 * Data for the audition emails (App\Mail\Audition*Mailer), shared by the
 * public endpoints, the director/admin registrant emails and the Email
 * Templates page's samples.
 */
class AuditionEmails
{
    /** The public audition page. */
    public static function pageUrl(): string
    {
        return url('/audition');
    }

    /** The show's Registrations tab on the director page. */
    public static function directorUrl(Audition $audition): string
    {
        return url('/director/show/' . $audition->show_id . '?tab=registrations');
    }

    /**
     * Who replies to registrant emails go to: the first director recipient.
     *
     * @return array{director_name: ?string, director_email: ?string}
     */
    public static function replyDirector(Audition $audition): array
    {
        $first = $audition->directorRecipients()[0] ?? null;

        // No director email: replies go to the admin address, unnamed (the
        // emails then say "the director" rather than the box office's name).
        $isFallback = $first && strcasecmp((string) $first['email'], (string) config('mail.admin_to.address')) === 0;

        return [
            'director_name' => $isFallback ? null : ($first['name'] ?? null),
            'director_email' => $first['email'] ?? null,
        ];
    }

    /** AuditionRegistrationConfirmationMailer's data. */
    public static function confirmation(Audition $audition, string $firstName): array
    {
        $audition->loadMissing(['show', 'sessions', 'callbacks', 'roles', 'files']);
        $notice = AuditionNotice::data(AuditionForm::present($audition), $audition->show);

        return [
            'first_name' => $firstName,
            'show_name' => $audition->show->name,
            'sessions' => $notice['sessions'],
            'callbacks' => $notice['callbacks'],
            'location' => $notice['location'],
            'files' => $audition->files
                ->map(fn (AuditionFile $f) => ['name' => $f->original_name, 'url' => $f->downloadUrl()])
                ->all(),
            'page_url' => self::pageUrl(),
        ] + self::replyDirector($audition);
    }
}
