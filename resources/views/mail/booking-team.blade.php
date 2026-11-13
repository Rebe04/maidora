{!! $headline !!}

{!! $intro !!}

@foreach ($rows as $label => $value)
{!! str_pad($label.':', 14) !!}{!! filled($value) ? $value : '—' !!}
@endforeach

Open in the admin: {!! $adminUrl !!}

{{-- Plain-text email: values are printed raw on purpose, since escaping would turn "Tom & Jerry's" into HTML entities. --}}
