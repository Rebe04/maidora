@props(['title', 'preheader' => '', 'intro' => null, 'actionUrl' => null, 'actionLabel' => null])
@php($business = \App\Support\Settings::business())
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light">
    <meta name="supported-color-schemes" content="light">
    <title>{{ $title }}</title>
</head>
<body style="margin:0;padding:0;background-color:#efe9df;-webkit-text-size-adjust:100%;">
    {{-- Inbox preview text, hidden in the message itself. --}}
    <div style="display:none;max-height:0;overflow:hidden;opacity:0;color:transparent;">{{ $preheader }}&#8199;&#65279;&#847;&#8199;&#65279;&#847;</div>
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background-color:#efe9df;">
        <tr>
            <td align="center" style="padding:32px 16px;">
                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="max-width:600px;">
                    {{-- Brand header --}}
                    <tr>
                        <td style="background-color:#0f3b35;border-radius:24px 24px 0 0;padding:28px 32px;">
                            <span style="font-family:Georgia,'Times New Roman',serif;font-size:22px;letter-spacing:4px;color:#ffffff;">
                                <span style="color:#7fd1c1;">&#10022;</span>&nbsp;MAIDORA
                            </span>
                            <div style="font-family:Arial,Helvetica,sans-serif;font-size:10px;letter-spacing:3px;color:#a7c7c0;text-transform:uppercase;padding-top:4px;">Cleaning Services &middot; Adelaide</div>
                        </td>
                    </tr>
                    {{-- Card --}}
                    <tr>
                        <td style="background-color:#fbf8f2;border-radius:0 0 24px 24px;padding:36px 32px 32px;">
                            <h1 style="margin:0 0 12px;font-family:Georgia,'Times New Roman',serif;font-weight:normal;font-size:28px;line-height:1.25;color:#1d2b28;">{{ $title }}</h1>
                            @if ($intro)
                                <p style="margin:0 0 24px;font-family:Arial,Helvetica,sans-serif;font-size:16px;line-height:1.6;color:#4f5d59;">{{ $intro }}</p>
                            @endif

                            {{ $slot }}

                            @if ($actionUrl && $actionLabel)
                                <table role="presentation" cellpadding="0" cellspacing="0" border="0" style="margin-top:28px;">
                                    <tr>
                                        <td style="border-radius:999px;background-color:#1f7a6c;">
                                            <a href="{{ $actionUrl }}" style="display:inline-block;padding:14px 28px;font-family:Arial,Helvetica,sans-serif;font-size:15px;font-weight:bold;color:#ffffff;text-decoration:none;border-radius:999px;">{{ $actionLabel }}</a>
                                        </td>
                                    </tr>
                                </table>
                            @endif
                        </td>
                    </tr>
                    {{-- Footer --}}
                    <tr>
                        <td style="padding:24px 32px;font-family:Arial,Helvetica,sans-serif;font-size:12px;line-height:1.6;color:#6b7774;text-align:center;">
                            {{ $business['name'] }} &middot; {{ $business['locality'] }}
                            @if ($business['phone'])
                                <br>{{ $business['phone'] }}
                            @endif
                            @if ($business['email'])
                                &middot; <a href="mailto:{{ $business['email'] }}" style="color:#1f7a6c;">{{ $business['email'] }}</a>
                            @endif
                            @if ($business['abn'])
                                <br>ABN {{ $business['abn'] }}
                            @endif
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
