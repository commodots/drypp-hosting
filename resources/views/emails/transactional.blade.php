<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light">
    <title>{{ config('app.name', 'Drypp') }}</title>
</head>
<body style="margin:0;padding:0;background-color:#f3f6fc;font-family:Arial,Helvetica,sans-serif;color:#17233d;">
    <table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%" style="background-color:#f3f6fc;padding:32px 12px;">
        <tr><td align="center">
            <table role="presentation" cellpadding="0" cellspacing="0" border="0" width="600" style="width:100%;max-width:600px;background:#ffffff;border:1px solid #e4eaf4;border-radius:14px;overflow:hidden;">
                <tr><td align="center" style="padding:25px 24px;background:#10213e;background-image:linear-gradient(110deg,#0b1530,#17345c);">
                    <table role="presentation" cellpadding="0" cellspacing="0" border="0"><tr>
                        <td valign="middle" align="center" width="38" height="38" style="width:38px;height:38px;border-radius:12px;background:#4169f5;background-image:linear-gradient(135deg,#4169f5,#48c9dc);color:#ffffff;font-size:22px;font-weight:bold;">◒</td>
                        <td valign="middle" style="padding-left:10px;color:#ffffff;font-size:27px;font-weight:800;letter-spacing:-1px;">drypp</td>
                    </tr></table>
                    <div style="padding-top:9px;color:#8edbe8;font-size:10px;font-weight:bold;letter-spacing:2px;text-transform:uppercase;">Customer workspace</div>
                </td></tr>
                <tr><td style="padding:34px 32px 28px;">
                    <p style="margin:0 0 22px;color:#17233d;font-size:16px;line-height:1.65;">{{ $greeting }}</p>
                    @foreach ($lines as $line)
                        <p style="margin:0 0 14px;color:#52617d;font-size:14px;line-height:1.75;">{{ $line }}</p>
                    @endforeach
                    @if ($actionLabel && $actionUrl)
                        <table role="presentation" cellpadding="0" cellspacing="0" border="0" style="margin:26px 0 8px;"><tr>
                            <td align="center" bgcolor="#4169f5" style="border-radius:9px;">
                                <a href="{{ $actionUrl }}" style="display:inline-block;padding:13px 22px;color:#ffffff;font-size:14px;font-weight:bold;text-decoration:none;border-radius:9px;">{{ $actionLabel }}</a>
                            </td>
                        </tr></table>
                    @endif
                    <p style="margin:25px 0 0;color:#52617d;font-size:14px;line-height:1.7;">Thank you for choosing Drypp.<br><strong style="color:#17233d;">The Drypp Team</strong></p>
                </td></tr>
                <tr><td align="center" style="padding:20px 24px;background:#f8faff;border-top:1px solid #e4eaf4;">
                    <p style="margin:0 0 6px;color:#71809b;font-size:11px;line-height:1.6;">Hosting · Domains · Email Marketing</p>
                    <p style="margin:0;color:#8a96aa;font-size:11px;line-height:1.6;">© {{ date('Y') }} Drypp. All rights reserved.</p>
                    <p style="margin:7px 0 0;color:#8a96aa;font-size:11px;">This is an automated service email. Please do not reply directly.</p>
                </td></tr>
            </table>
        </td></tr>
    </table>
</body>
</html>
