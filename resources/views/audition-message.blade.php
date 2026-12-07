<div>
    <p>Hello {{ $name }},</p>

    {{-- Written in the director's editor, already sanitized by App\Helpers\EmailHtml. --}}
    <div>{!! $body !!}</div>

    <p style="font-size: 12px; color: #757575;">
        You're receiving this because you registered to audition for {{ $show_name }}.
        Reply to this email to reach @if($director_name)the director, {{ $director_name }}@else the director @endif.
    </p>
</div>
