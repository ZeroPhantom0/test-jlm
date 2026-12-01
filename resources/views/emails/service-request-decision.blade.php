@php
    $approved = ($details['decision'] ?? '') === 'approved';
    $type     = $details['type'] ?? 'Request';
@endphp
<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $type }} {{ $approved ? 'Approved' : 'Rejected' }}</title>
</head>
<body style="font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif; background: #f8fafc; padding: 40px 20px; margin: 0;">
    <div style="max-width: 520px; margin: 0 auto; background: #ffffff; border-radius: 16px; box-shadow: 0 4px 24px rgba(0,0,0,0.06); overflow: hidden;">

        {{-- Header --}}
        <div style="background: {{ $approved ? 'linear-gradient(135deg, #10b981 0%, #059669 100%)' : 'linear-gradient(135deg, #f43f5e 0%, #e11d48 100%)' }}; padding: 36px 32px; text-align: center;">
            <div style="width: 64px; height: 64px; background: rgba(255,255,255,0.2); border-radius: 50%; margin: 0 auto 16px; line-height: 64px; text-align: center;">
                <span style="color: #ffffff; font-size: 32px; font-weight: 300; line-height: 1; display: inline-block; vertical-align: middle;">{!! $approved ? '&#10003;' : '&#10005;' !!}</span>
            </div>
            <h1 style="color: #ffffff; margin: 0; font-size: 22px; font-weight: 700;">{{ $type }} {{ $approved ? 'Approved!' : 'Not Approved' }}</h1>
            <p style="color: {{ $approved ? '#ecfdf5' : '#ffe4e6' }}; margin: 8px 0 0; font-size: 14px;">JLM Cozy Cabin</p>
        </div>

        {{-- Body --}}
        <div style="padding: 32px;">
            <p style="color: #334155; font-size: 15px; margin: 0 0 8px;">Hi <strong>{{ $details['name'] ?? 'there' }}</strong>,</p>
            <p style="color: #64748b; font-size: 14px; line-height: 1.6; margin: 0 0 24px;">
                @if($approved)
                    Your {{ strtolower($type) }} request has been reviewed and <strong style="color: #10b981;">approved</strong>.
                @else
                    We're sorry — your {{ strtolower($type) }} request was <strong style="color: #e11d48;">not approved</strong>.
                    Any unverified payment for it has been cancelled.
                @endif
            </p>

            <div style="background: {{ $approved ? '#f0fdf4' : '#fff1f2' }}; border: 1px solid {{ $approved ? '#bbf7d0' : '#fecdd3' }}; border-radius: 12px; padding: 20px; margin-bottom: 24px;">
                <h3 style="color: {{ $approved ? '#166534' : '#9f1239' }}; font-size: 13px; font-weight: 700; margin: 0 0 16px; text-transform: uppercase; letter-spacing: 0.5px;">Request Details</h3>
                <table style="width: 100%; border-collapse: collapse;">
                    <tr>
                        <td style="padding: 8px 0; color: #64748b; font-size: 13px;">Reference No.</td>
                        <td style="padding: 8px 0; color: #0f172a; font-size: 13px; font-weight: 600; text-align: right;">{{ $details['reference'] ?? '-' }}</td>
                    </tr>
                    @foreach(($details['rows'] ?? []) as $label => $value)
                    <tr>
                        <td style="padding: 8px 0; color: #64748b; font-size: 13px;">{{ $label }}</td>
                        <td style="padding: 8px 0; color: #0f172a; font-size: 13px; font-weight: 600; text-align: right;">{{ $value }}</td>
                    </tr>
                    @endforeach
                </table>
            </div>

            @if(! empty($details['notes']))
            <div style="background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 12px; padding: 20px; margin-bottom: 24px;">
                <h3 style="color: #475569; font-size: 13px; font-weight: 700; margin: 0 0 8px; text-transform: uppercase; letter-spacing: 0.5px;">{{ $approved ? 'Note from Admin' : 'Reason' }}</h3>
                <p style="color: #334155; font-size: 14px; line-height: 1.6; margin: 0;">{{ $details['notes'] }}</p>
            </div>
            @endif

            <p style="color: #64748b; font-size: 14px; line-height: 1.6; margin: 0 0 8px;">
                @if($approved)
                    Log in to your tenant portal to see your updated stay and any balance due.
                @else
                    You can submit a new request from the Services page in your tenant portal.
                @endif
            </p>
        </div>

        {{-- Footer --}}
        <div style="background: #f8fafc; padding: 20px 32px; text-align: center; border-top: 1px solid #e2e8f0;">
            <p style="color: #94a3b8; font-size: 12px; margin: 0;">
                This is an automated message from JLM Cozy Cabin. Please do not reply directly to this email.
            </p>
        </div>
    </div>
</body>
</html>
