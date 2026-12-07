<div style="font-family: sans-serif; max-width: 600px; margin: 0 auto; color: #333;">
    <p>Hello {{ $name }},</p>

    <p>Tap the button to sign in to the ACT director page on <strong>{{ $device_name }}</strong>.</p>

    <p style="margin: 28px 0;">
        <a href="{{ $link }}" style="background: #26215c; color: #fff; padding: 14px 28px; border-radius: 6px; text-decoration: none; font-weight: bold; display: inline-block;">
            Sign me in
        </a>
    </p>

    <p>After you tap it, go back to the director page — it signs you in by itself. The button works once, for {{ $minutes }} minutes.</p>

    <p style="font-size: 12px; color: #757575;">
        Didn't ask to sign in? Just ignore this email; nobody gets in unless the button is tapped.
    </p>
</div>
