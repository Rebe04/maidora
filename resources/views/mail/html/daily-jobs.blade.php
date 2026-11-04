<x-mail.layout
    :title="'Today’s cleans'"
    :preheader="count($jobs).' '.(count($jobs) === 1 ? 'clean' : 'cleans').' on '.$heading"
    :intro="$heading"
    :action-url="$runSheetUrl"
    action-label="Open the run sheet"
>
    @if ($jobs === [])
        <p style="margin:0;font-family:Arial,Helvetica,sans-serif;font-size:15px;line-height:1.6;color:#4f5d59;">No cleans booked for today.</p>
    @else
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="border-collapse:collapse;">
            @foreach ($jobs as $job)
                <tr>
                    <td valign="top" style="padding:10px 12px 10px 0;border-bottom:1px solid #e6dfd2;width:22%;font-family:Arial,Helvetica,sans-serif;font-size:14px;font-weight:bold;color:#1d2b28;">{{ $job['time'] }}</td>
                    <td valign="top" style="padding:10px 0;border-bottom:1px solid #e6dfd2;font-family:Arial,Helvetica,sans-serif;font-size:14px;line-height:1.5;color:#1d2b28;">
                        {{ $job['customer'] }} · {{ $job['suburb'] }}{{ $job['pending'] ? ' · not confirmed yet' : '' }}<br>
                        <span style="color:#6b7774;">{{ $job['service'] }} · {{ $job['team'] }}</span>
                    </td>
                </tr>
            @endforeach
        </table>
    @endif
    @if ($pending > 0)
        <p style="margin:20px 0 0;font-family:Arial,Helvetica,sans-serif;font-size:14px;line-height:1.6;color:#4f5d59;"><a href="{{ $pendingUrl }}" style="color:#1f7a6c;font-weight:bold;">{{ $pending }} {{ $pending === 1 ? 'booking request' : 'booking requests' }}</a> waiting for you to confirm.</p>
    @endif
    @if ($attention > 0)
        <p style="margin:12px 0 0;font-family:Arial,Helvetica,sans-serif;font-size:14px;line-height:1.6;color:#4f5d59;"><a href="{{ $attentionUrl }}" style="color:#1f7a6c;font-weight:bold;">{{ $attention }} {{ $attention === 1 ? 'booking needs' : 'bookings need' }}</a> your attention.</p>
    @endif
</x-mail.layout>
