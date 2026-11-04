Today’s cleans: {!! $heading !!}

@forelse ($jobs as $job)
{!! str_pad($job['time'], 9) !!}{!! $job['customer'] !!} · {!! $job['suburb'] !!}{!! $job['pending'] ? ' · not confirmed yet' : '' !!}
         {!! $job['service'] !!} · {!! $job['team'] !!}
@empty
No cleans booked for today.
@endforelse
@if ($pending > 0)

{!! $pending !!} {!! $pending === 1 ? 'booking request' : 'booking requests' !!} waiting for you to confirm: {!! $pendingUrl !!}
@endif
@if ($attention > 0)

{!! $attention !!} {!! $attention === 1 ? 'booking needs' : 'bookings need' !!} your attention: {!! $attentionUrl !!}
@endif

The run sheet: {!! $runSheetUrl !!}

{{-- Plain-text email: values are printed raw on purpose, since escaping would turn "Tom & Jerry's" into HTML entities. --}}
