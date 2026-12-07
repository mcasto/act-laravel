<div style="font-family: sans-serif; max-width: 600px; margin: 0 auto; color: #333;">
    <p>Hello {{ $first_name }},</p>

    <p>Thanks for registering to audition for <strong>{{ $show_name }}</strong>! Here are the details.</p>

    @if(!empty($sessions))
    <h3 style="margin-bottom: 4px;">Auditions</h3>
    <ul style="margin-top: 0; padding-left: 20px; line-height: 1.6;">
        @foreach($sessions as $s)
        <li>{{ $s['date'] }}@if($s['time']), {{ $s['time'] }}@endif @if($s['note'])<br><span style="color: #555;">{{ $s['note'] }}</span>@endif</li>
        @endforeach
    </ul>
    @endif

    @if(!empty($callbacks))
    <h3 style="margin-bottom: 4px;">Callbacks</h3>
    <ul style="margin-top: 0; padding-left: 20px; line-height: 1.6;">
        @foreach($callbacks as $s)
        <li>{{ $s['date'] }}@if($s['time']), {{ $s['time'] }}@endif @if($s['note'])<br><span style="color: #555;">{{ $s['note'] }}</span>@endif</li>
        @endforeach
    </ul>
    @endif

    @if(!empty($location))
    <h3 style="margin-bottom: 4px;">Where</h3>
    <p style="margin-top: 0;">{!! collect($location)->map(fn ($line) => e($line))->join('<br>') !!}</p>
    @endif

    @if(!empty($files))
    <h3 style="margin-bottom: 4px;">Scripts &amp; sides</h3>
    <ul style="margin-top: 0; padding-left: 20px; line-height: 1.6;">
        @foreach($files as $f)
        <li><a href="{{ $f['url'] }}" style="color: #1976d2;">{{ $f['name'] }}</a></li>
        @endforeach
    </ul>
    @endif

    <p>The full audition details are always at <a href="{{ $page_url }}" style="color: #1976d2;">{{ $page_url }}</a>.</p>

    <p style="font-size: 12px; color: #757575;">
        @if($director_name)
        Questions? Just reply to this email to reach the director, {{ $director_name }}.
        @else
        Questions? Just reply to this email.
        @endif
    </p>
</div>
