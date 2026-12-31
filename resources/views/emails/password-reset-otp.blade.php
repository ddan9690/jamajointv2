<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Password Reset Verification Code</title>
</head>
<body style="margin: 0; padding: 0; background-color: #f3f4f6; font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif; color: #111827;">
    <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="background-color: #f3f4f6; padding: 24px 12px;">
        <tr>
            <td align="center">
                <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="max-width: 520px; background-color: #ffffff; border: 1px solid #e5e7eb; border-radius: 8px; overflow: hidden;">
                    <tr>
                        <td style="padding: 24px 28px 16px 28px; border-bottom: 1px solid #e5e7eb; text-align: center;">
                            <div style="font-size: 20px; font-weight: 700; color: #111827;">{{ $appName }}</div>
                            <div style="margin-top: 4px; font-size: 13px; color: #4b5563;">Password Reset Verification Code</div>
                        </td>
                    </tr>
                    <tr>
                        <td style="padding: 24px 28px; font-size: 14px; line-height: 1.6; color: #1f2937;">
                            <p style="margin: 0 0 14px 0;">Hello {{ $userName }},</p>

                            <p style="margin: 0 0 16px 0;">
                                We received a request to reset the password associated with your account.
                            </p>

                            <p style="margin: 0 0 12px 0;">Your password reset verification code is:</p>

                            <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="margin: 0 0 16px 0;">
                                <tr>
                                    <td align="center" style="background-color: #f8fafc; border: 1px solid #cbd5e1; border-radius: 8px; padding: 18px 16px;">
                                        <span style="display: inline-block; font-family: 'Courier New', Courier, monospace; font-size: 32px; font-weight: 700; letter-spacing: 10px; color: #0f172a; -webkit-user-select: all; -moz-user-select: all; -ms-user-select: all; user-select: all;">{{ $otp }}</span>
                                    </td>
                                </tr>
                            </table>

                            <p style="margin: 0 0 14px 0; font-size: 12px; color: #4b5563; text-align: center;">
                                Tap or highlight the 4-digit code above to copy it.
                            </p>

                            <p style="margin: 0 0 14px 0;">
                                This verification code expires in <strong>{{ $expiresInMinutes }} minutes</strong>.
                            </p>

                            <p style="margin: 0 0 18px 0; color: #4b5563;">
                                If you did not request a password reset, you can safely ignore this email.
                            </p>

                            <p style="margin: 0;">
                                Regards,<br>
                                <strong>{{ $appName }} Team</strong>
                            </p>
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
