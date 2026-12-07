<div style="font-family: sans-serif; max-width: 600px; margin: 0 auto;">
    <h2 style="color: #333; border-bottom: 2px solid #e0e0e0; padding-bottom: 8px;">
        {{ $subject }}
    </h2>

    <p style="color: #555;">
        From <strong>{{ $name }}</strong> (<a href="mailto:{{ $email }}" style="color: #1976d2;">{{ $email }}</a>),
        via the {{ $show_name }} audition page.
    </p>

    <div style="white-space: pre-wrap; line-height: 1.5; padding: 12px; background: #f5f5f5; border-radius: 4px;">{{ $body_text }}</div>

    <p style="font-size: 12px; color: #757575;">Reply to this email to answer {{ $name }}.</p>
</div>
