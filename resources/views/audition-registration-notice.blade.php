<div style="font-family: sans-serif; max-width: 600px; margin: 0 auto;">
    <h2 style="color: #333; border-bottom: 2px solid #e0e0e0; padding-bottom: 8px;">
        {{ $updated ? 'Updated audition registration' : 'New audition registration' }} — {{ $show_name }}
    </h2>

    <table style="width: 100%; border-collapse: collapse; margin-bottom: 24px;">
        <tr>
            <td style="padding: 8px 12px; font-weight: bold; width: 140px; color: #555;">Name</td>
            <td style="padding: 8px 12px;">{{ $name }}</td>
        </tr>
        <tr style="background: #f5f5f5;">
            <td style="padding: 8px 12px; font-weight: bold; color: #555;">Email</td>
            <td style="padding: 8px 12px;"><a href="mailto:{{ $email }}" style="color: #1976d2;">{{ $email }}</a></td>
        </tr>
        <tr>
            <td style="padding: 8px 12px; font-weight: bold; color: #555;">WhatsApp / phone</td>
            <td style="padding: 8px 12px;">{{ $phone }}</td>
        </tr>
    </table>

    <p>{{ $total }} {{ $total === 1 ? 'person has' : 'people have' }} registered so far. See them all on the director page:
        <a href="{{ $director_url }}" style="color: #1976d2;">{{ $director_url }}</a></p>

    <p style="font-size: 12px; color: #757575;">Reply to this email to reach {{ $name }}.</p>
</div>
