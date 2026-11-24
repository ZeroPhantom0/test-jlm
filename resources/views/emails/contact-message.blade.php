<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>New Inquiry</title>
</head>
<body style="font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif; background: #f8fafc; padding: 40px 20px; margin: 0;">
    <div style="max-width: 560px; margin: 0 auto; background: #ffffff; border-radius: 16px; box-shadow: 0 4px 24px rgba(0,0,0,0.06); overflow: hidden;">
        {{-- Header --}}
        <div style="background: #001d4c; padding: 32px; text-align: center;">
            <h1 style="color: #ffffff; margin: 0; font-size: 22px; font-weight: 700;">New Inquiry</h1>
            <p style="color: #ff8904; margin: 8px 0 0; font-size: 14px; font-weight: 600;">Sent from the JLM Cozy Cabin website</p>
        </div>

        {{-- Body --}}
        <div style="padding: 32px;">
            <table role="presentation" style="width: 100%; border-collapse: collapse; margin-bottom: 24px; font-size: 14px;">
                <tr>
                    <td style="padding: 8px 0; color: #64748b; width: 90px;">Name</td>
                    <td style="padding: 8px 0; color: #0f172a; font-weight: 600;">{{ $fullName }}</td>
                </tr>
                <tr>
                    <td style="padding: 8px 0; color: #64748b;">Email</td>
                    <td style="padding: 8px 0;"><a href="mailto:{{ $senderEmail }}" style="color: #e06800; font-weight: 600; text-decoration: none;">{{ $senderEmail }}</a></td>
                </tr>
                <tr>
                    <td style="padding: 8px 0; color: #64748b;">Sent</td>
                    <td style="padding: 8px 0; color: #0f172a;">{{ $sentAt }}</td>
                </tr>
            </table>

            <p style="color: #64748b; font-size: 12px; margin: 0 0 8px; text-transform: uppercase; letter-spacing: 0.5px; font-weight: 700;">Message</p>
            <div style="background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 12px; padding: 16px 20px; color: #334155; font-size: 14px; line-height: 1.6; white-space: pre-wrap;">{{ $body }}</div>
        </div>

        {{-- Footer --}}
        <div style="background: #f8fafc; padding: 20px 32px; text-align: center; border-top: 1px solid #e2e8f0;">
            <p style="color: #94a3b8; font-size: 12px; margin: 0;">
                Reply to this email to answer {{ $fullName }} directly.
            </p>
        </div>
    </div>
</body>
</html>
