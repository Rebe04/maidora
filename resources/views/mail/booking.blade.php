{!! $headline !!}

{!! $intro !!}

Your booking
@foreach ($rows as $label => $value)
{!! str_pad($label.':', 14) !!}{!! filled($value) ? $value : '—' !!}
@endforeach
@if ($note)

{!! $note !!}
@endif
@if ($action)

{!! $action['label'] !!}: {!! $action['url'] !!}
@endif

Questions? Just reply to this email{!! $phone ? ' or call us on '.$phone : '' !!}.

{!! $businessName !!}

{{-- Plain-text email: values are printed raw on purpose, since escaping would turn "Tom & Jerry's" into HTML entities. --}}
