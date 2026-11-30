<!DOCTYPE html>
<html lang="fr">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width"></head>
<body style="margin:0;background:#f4f7fb;font-family:Montserrat,Arial,sans-serif;color:#0d1b2e">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f4f7fb;padding:24px 12px">
    <tr><td align="center">
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:560px;background:#ffffff;border-radius:14px;overflow:hidden;border:1px solid #e3e9f2">
            <tr><td style="background:#1a2942;padding:20px 28px">
                <img src="{{ asset('logo.png') }}" alt="Go Exploria" height="40" style="background:#fff;border-radius:8px;padding:5px 9px">
            </td></tr>
            <tr><td style="padding:28px;font-size:15px;line-height:1.6">
                @yield('content')
            </td></tr>
            <tr><td style="padding:16px 28px;background:#f8fafd;color:#5b6b82;font-size:12px;border-top:1px solid #e3e9f2">
                Go Exploria — <a href="{{ url('/') }}" style="color:#1a73e8">{{ parse_url(url('/'), PHP_URL_HOST) }}</a>
            </td></tr>
        </table>
    </td></tr>
</table>
</body>
</html>
