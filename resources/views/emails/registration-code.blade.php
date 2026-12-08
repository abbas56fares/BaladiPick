{{--
    Hand-written table-and-inline-CSS HTML, not a Blade component: mail clients
    do not load a stylesheet and Outlook ignores most modern layout. The Souk
    palette is hard-coded here for the same reason — Tailwind's theme variables
    never reach an inbox.
--}}
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Your BaladiPick confirmation code</title>
</head>
<body style="margin:0;padding:0;background:#F4F5F1;font-family:Arial,Helvetica,sans-serif;color:#14241B;">
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background:#F4F5F1;padding:24px 12px;">
        <tr>
            <td align="center">
                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0"
                       style="max-width:520px;background:#FFFFFF;border:1px solid #DCE3DB;border-radius:12px;">
                    <tr>
                        <td style="background:#10261C;padding:18px 24px;border-radius:12px 12px 0 0;">
                            <span style="color:#D3E2D8;font-size:18px;font-weight:bold;letter-spacing:-0.02em;">BaladiPick</span>
                        </td>
                    </tr>
                    <tr>
                        <td style="padding:24px;">
                            <p style="margin:0 0 16px;font-size:16px;font-weight:bold;">Hello {{ $registration->name }},</p>

                            <p style="margin:0 0 20px;font-size:14px;line-height:22px;color:#4E6356;">
                                Here is the code that confirms this email address belongs to you. Enter it on the
                                page you just left to finish setting up your
                                {{ $registration->role === 'shop' ? 'shop' : 'driver' }} account.
                            </p>

                            <table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%">
                                <tr>
                                    <td align="center" style="background:#F4F5F1;border:1px solid #DCE3DB;border-radius:12px;padding:20px;">
                                        <span style="font-size:34px;font-weight:bold;letter-spacing:8px;color:#0F5132;">{{ $code }}</span>
                                    </td>
                                </tr>
                            </table>

                            <p style="margin:20px 0 0;font-size:13px;line-height:20px;color:#7F9387;">
                                The code expires in {{ \App\Models\PendingRegistration::CODE_LIFETIME_MINUTES }} minutes.
                                If it runs out, ask for a new one on the same page.
                            </p>

                            <p style="margin:16px 0 0;font-size:13px;line-height:20px;color:#7F9387;">
                                If you did not try to register with BaladiPick, you can ignore this email — no
                                account exists until this code is entered, and the request is deleted on its own.
                            </p>
                        </td>
                    </tr>
                    <tr>
                        <td style="padding:14px 24px;border-top:1px solid #DCE3DB;font-size:12px;color:#7F9387;">
                            BaladiPick — local delivery for Lebanese shops.
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
