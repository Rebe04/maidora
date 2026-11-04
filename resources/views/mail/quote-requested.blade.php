New quote request from the Maidora website

Service:        {!! $quote->serviceLabel() !!}
Suburb:         {!! $quote->suburb !!}
Bedrooms:       {!! $quote->bedrooms ?? '—' !!}
Bathrooms:      {!! $quote->bathrooms ?? '—' !!}
Frequency:      {!! $frequency ?? '—' !!}
Preferred date: {!! $quote->preferred_date?->format('j M Y') ?? '—' !!}

Priorities / notes:
{!! $quote->priorities ?? '—' !!}

Contact
Name:  {!! $quote->name !!}
Email: {!! $quote->email !!}
Phone: {!! $quote->phone ?? '—' !!}

{{-- Plain-text email: values are printed raw on purpose, since escaping would turn "Tom & Jerry's" into HTML entities. --}}
