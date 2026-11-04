Thanks{!! $firstName ? ', '.$firstName : '' !!}. We’ve got your request.

We’ll look over your details and get back to you with a tailored quote for your home.

What you asked for
Service:        {!! $quote->serviceLabel() !!}
Bedrooms:       {!! $quote->bedrooms ?? '—' !!}
Bathrooms:      {!! $quote->bathrooms ?? '—' !!}
How often:      {!! $frequency ?? '—' !!}
Preferred date: {!! $quote->preferred_date?->format('D j M Y') ?? '—' !!}

Need to change something? Just reply to this email{!! $phone ? ' or call us on '.$phone : '' !!}.
Didn’t ask for a quote? You can ignore this email.

{!! $businessName !!}

{{-- Plain-text email: values are printed raw on purpose, since escaping would turn "Tom & Jerry's" into HTML entities. --}}
