<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>New Invoice</title>
</head>
<body style="font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif; background: #f8fafc; padding: 40px 20px; margin: 0;">
    <div style="max-width: 520px; margin: 0 auto; background: #ffffff; border-radius: 16px; box-shadow: 0 4px 24px rgba(0,0,0,0.06); overflow: hidden;">

        {{-- Header --}}
        <div style="background: linear-gradient(135deg, #ff8a1f 0%, #e06800 100%); padding: 36px 32px; text-align: center;">
            <div style="width: 64px; height: 64px; background: rgba(255,255,255,0.2); border-radius: 50%; margin: 0 auto 16px; line-height: 64px; text-align: center;">
                <span style="color: #ffffff; font-size: 30px; font-weight: 700; line-height: 1; display: inline-block; vertical-align: middle;">&#8369;</span>
            </div>
            <h1 style="color: #ffffff; margin: 0; font-size: 22px; font-weight: 700;">New Invoice</h1>
            <p style="color: #fff7ed; margin: 8px 0 0; font-size: 14px;">JLM Cozy Cabin</p>
        </div>

        {{-- Body --}}
        <div style="padding: 32px;">
            <p style="color: #334155; font-size: 15px; margin: 0 0 8px;">Hi <strong>{{ $invoice->tenant_name }}</strong>,</p>
            <p style="color: #64748b; font-size: 14px; line-height: 1.6; margin: 0 0 24px;">
                A new bill has been added to your account. Here are the details.
            </p>

            <div style="background: #fff7ed; border: 1px solid #fed7aa; border-radius: 12px; padding: 20px; margin-bottom: 24px;">
                <h3 style="color: #9a3412; font-size: 13px; font-weight: 700; margin: 0 0 16px; text-transform: uppercase; letter-spacing: 0.5px;">Invoice Details</h3>
                <table style="width: 100%; border-collapse: collapse;">
                    <tr>
                        <td style="padding: 8px 0; color: #64748b; font-size: 13px;">Invoice No.</td>
                        <td style="padding: 8px 0; color: #0f172a; font-size: 13px; font-weight: 600; text-align: right;">{{ strtoupper($invoice->transaction_no) }}</td>
                    </tr>
                    <tr>
                        <td style="padding: 8px 0; color: #64748b; font-size: 13px;">For</td>
                        <td style="padding: 8px 0; color: #0f172a; font-size: 13px; font-weight: 600; text-align: right;">{{ $invoice->description }}</td>
                    </tr>
                    @if($invoice->room_number)
                    <tr>
                        <td style="padding: 8px 0; color: #64748b; font-size: 13px;">Room</td>
                        <td style="padding: 8px 0; color: #0f172a; font-size: 13px; font-weight: 600; text-align: right;">Room {{ $invoice->room_number }}</td>
                    </tr>
                    @endif
                    <tr>
                        <td style="padding: 8px 0; color: #64748b; font-size: 13px;">Total</td>
                        <td style="padding: 8px 0; color: #0f172a; font-size: 13px; font-weight: 600; text-align: right;">&#8369;{{ number_format((float) $invoice->total_amount, 2) }}</td>
                    </tr>
                    @if((float) $invoice->amount_paid > 0)
                    <tr>
                        <td style="padding: 8px 0; color: #64748b; font-size: 13px;">Already Paid</td>
                        <td style="padding: 8px 0; color: #0f172a; font-size: 13px; font-weight: 600; text-align: right;">&#8369;{{ number_format((float) $invoice->amount_paid, 2) }}</td>
                    </tr>
                    @endif
                    <tr>
                        <td style="padding: 8px 0; color: #64748b; font-size: 13px;">Balance Due</td>
                        <td style="padding: 8px 0; color: #c2410c; font-size: 14px; font-weight: 800; text-align: right;">&#8369;{{ number_format((float) $invoice->balance, 2) }}</td>
                    </tr>
                    @if($invoice->due_date)
                    <tr>
                        <td style="padding: 8px 0; color: #64748b; font-size: 13px;">Due Date</td>
                        <td style="padding: 8px 0; color: #0f172a; font-size: 13px; font-weight: 600; text-align: right;">{{ $invoice->due_date->format('M d, Y') }}</td>
                    </tr>
                    @endif
                </table>
            </div>

            <p style="color: #64748b; font-size: 14px; line-height: 1.6; margin: 0 0 8px;">
                Log in to your tenant portal to pay via GCash or see your full billing history.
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
