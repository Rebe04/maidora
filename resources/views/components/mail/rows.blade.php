@props(['rows', 'heading' => null])
{{-- Label/value rows. Values are visitor input: always escaped; line breaks are kept. --}}
@if ($heading)
    <h2 style="margin:24px 0 8px;font-family:Arial,Helvetica,sans-serif;font-size:12px;letter-spacing:2px;text-transform:uppercase;color:#1f7a6c;">{{ $heading }}</h2>
@endif
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="border-collapse:collapse;">
    @foreach ($rows as $label => $value)
        <tr>
            <td valign="top" style="padding:10px 12px 10px 0;border-bottom:1px solid #e6dfd2;width:38%;font-family:Arial,Helvetica,sans-serif;font-size:14px;color:#6b7774;">{{ $label }}</td>
            <td valign="top" style="padding:10px 0;border-bottom:1px solid #e6dfd2;font-family:Arial,Helvetica,sans-serif;font-size:14px;line-height:1.5;color:#1d2b28;">{!! nl2br(e(filled($value) ? $value : '—')) !!}</td>
        </tr>
    @endforeach
</table>
