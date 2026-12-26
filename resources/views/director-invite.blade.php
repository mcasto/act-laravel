<div style="font-family: sans-serif; max-width: 600px; margin: 0 auto; color: #333;">
    <p>Hello {{ $name }},</p>

    <p>Here's your link to the ACT director page for <strong>{{ $show_name }}</strong>, where you can see ticket sales, auditions and registrations.</p>

    <p style="margin: 28px 0;">
        <a href="{{ $link }}" style="background: #26215c; color: #fff; padding: 14px 28px; border-radius: 6px; text-decoration: none; font-weight: bold; display: inline-block;">
            Open the director page
        </a>
    </p>

    <p>That's all you need to do: no password or code. The link works on your phone and your computer for {{ $days }} days, and each one stays signed in after you open it.</p>

    <p style="font-size: 12px; color: #757575;">
        This link is just for you. Anyone who opens it is signed in as you, so please don't forward this email.
    </p>
</div>
