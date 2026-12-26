<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Default Mailer
    |--------------------------------------------------------------------------
    |
    | This option controls the default mailer that is used to send all email
    | messages unless another mailer is explicitly specified when sending
    | the message. All additional mailers can be configured within the
    | "mailers" array. Examples of each type of mailer are provided.
    |
    */

    'default' => env('MAIL_MAILER', 'log'),

    /*
    |--------------------------------------------------------------------------
    | Mailer Configurations
    |--------------------------------------------------------------------------
    |
    | Here you may configure all of the mailers used by your application plus
    | their respective settings. Several examples have been configured for
    | you and you are free to add your own as your application requires.
    |
    | Laravel supports a variety of mail "transport" drivers that can be used
    | when delivering an email. You may specify which one you're using for
    | your mailers below. You may also add additional mailers if needed.
    |
    | Supported: "smtp", "sendmail", "mailgun", "ses", "ses-v2",
    |            "postmark", "resend", "log", "array",
    |            "failover", "roundrobin"
    |
    */

    'mailers' => [

        'smtp' => [
            'transport' => 'smtp',
            'scheme' => env('MAIL_SCHEME'),
            'url' => env('MAIL_URL'),
            'host' => env('MAIL_HOST', '127.0.0.1'),
            'port' => env('MAIL_PORT', 2525),
            'username' => env('MAIL_USERNAME'),
            'password' => env('MAIL_PASSWORD'),
            'timeout' => null,
            'local_domain' => env('MAIL_EHLO_DOMAIN', parse_url(env('APP_URL', 'http://localhost'), PHP_URL_HOST)),
        ],

        'ses' => [
            'transport' => 'ses',
        ],

        'postmark' => [
            'transport' => 'postmark',
            // 'message_stream_id' => env('POSTMARK_MESSAGE_STREAM_ID'),
            // 'client' => [
            //     'timeout' => 5,
            // ],
        ],

        'resend' => [
            'transport' => 'resend',
        ],

        'sendmail' => [
            'transport' => 'sendmail',
            'path' => env('MAIL_SENDMAIL_PATH', '/usr/sbin/sendmail -bs -i'),
        ],

        'log' => [
            'transport' => 'log',
            'channel' => env('MAIL_LOG_CHANNEL'),
        ],

        'array' => [
            'transport' => 'array',
        ],

        'failover' => [
            'transport' => 'failover',
            'mailers' => [
                'smtp',
                'log',
            ],
        ],

        'roundrobin' => [
            'transport' => 'roundrobin',
            'mailers' => [
                'ses',
                'postmark',
            ],
        ],

        'mailersend' => [
            'transport' => 'mailersend'
        ],

    ],

    /*
    |--------------------------------------------------------------------------
    | Global "From" Address
    |--------------------------------------------------------------------------
    |
    | You may wish for all emails sent by your application to be sent from
    | the same address. Here you may specify a name and address that is
    | used globally for all emails that are sent by your application.
    |
    */

    'comp_from' => [
        'address' => env('COMP_FROM_ADDRESS', 'hello@example.com'),
        'name' => 'Comp Tickets'
    ],

    'contact_from' => [
        'address' => env('CONTACT_FROM_ADDRESS', 'hello@example.com'),
        'name' => env('CONTACT_FROM_NAME', 'Example'),
    ],

    // Audition emails: registration confirmations/notices, the Contact the
    // director form, and directors' messages to registrants. Same sending
    // address as contact_from unless AUDITION_FROM_ADDRESS is set.
    'audition_from' => [
        'address' => env('AUDITION_FROM_ADDRESS', env('CONTACT_FROM_ADDRESS', 'hello@example.com')),
        'name' => env('AUDITION_FROM_NAME', 'ACT Auditions'),
    ],

    'class_from' => [
        'address' => env('CLASS_FROM_ADDRESS', 'hello@example.com'),
        'name' => env('CLASS_FROM_NAME', 'Example'),
    ],

    'ticket_sale_from' => [
        'address' => env('TICKET_SALE_FROM_ADDRESS', 'hello@example.com'),
        'name' => env('TICKET_SALE_FROM_NAME', 'Example'),
    ],

    'admin_to' => [
        'address' => env('MAIL_TO_ADDRESS'),
        'name' => env('MAIL_TO_NAME')
    ],

    /*
    | Where replies to the site's emails go (App\Mail\TemplatedMailable),
    | whatever address they were sent from. Emails that deliberately reply
    | to someone specific keep that: class messages reply to the instructor,
    | and staff notices about a patron's form reply to that patron.
    | Named default_reply_to, not reply_to — Laravel would otherwise add
    | mail.reply_to to every message on top of those.
    */
    'default_reply_to' => [
        'address' => env('MAIL_REPLY_TO'),
        'name' => env('MAIL_REPLY_TO_NAME', 'Azuay Community Theater'),
    ],

    // The box office admin — gets overdue Box Office Checklist alerts
    // (checklist:notify-overdue).
    'box_office' => [
        'address' => env('MAIL_BOX_OFFICE_ADDRESS', env('MAIL_TO_ADDRESS')),
    ],

    'volunteer_to' => [
        'address' => env('MAIL_TO_ADDRESS'),
        'name' => env('MAIL_TO_NAME')
    ],

    /*
    |--------------------------------------------------------------------------
    | CC on patron-facing emails
    |--------------------------------------------------------------------------
    |
    | When enabled, every email sent to a patron (purchase/comp/flex/angel/
    | course confirmations — see App\Helpers\PatronMail) is also CC'd to this
    | address. Deliberately separate from admin_to — this is for someone who
    | wants visibility into what patrons themselves are receiving, not the
    | box-office's own notification emails.
    |
    */

    'cc_patrons' => [
        'enabled' => env('CC', false),
        'address' => env('CC_EMAIL'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Reservation reminders
    |--------------------------------------------------------------------------
    |
    | Off by default: reminders:send only logs who it would email (to
    | reservation_reminders and the CSV logs in storage/app/private). Set
    | RESERVATION_REMINDERS_SEND=true to actually send the emails.
    |
    */

    'reservation_reminders' => [
        'send' => (bool) env('RESERVATION_REMINDERS_SEND', false),
    ],

    /*
    |--------------------------------------------------------------------------
    | Error notifications
    |--------------------------------------------------------------------------
    |
    | Every error-level log entry (unhandled exceptions, failed DB writes,
    | logger()->error() calls) is emailed here — see
    | App\Services\ErrorNotifier. Leave unset to disable.
    |
    */

    'error_notification' => [
        'address' => env('ERROR_NOTIFICATION_EMAIL'),
    ],
];
