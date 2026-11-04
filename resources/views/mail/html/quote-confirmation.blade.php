<x-mail.layout
    :title="'Thanks'.($firstName ? ', '.$firstName : '').'. We’ve got your request.'"
    preheader="We’ll be in touch with a tailored quote."
    intro="We’ll look over your details and get back to you with a tailored quote for your home."
>
    <x-mail.rows heading="What you asked for" :rows="[
        'Service' => $quote->serviceLabel(),
        'Bedrooms' => $quote->bedrooms,
        'Bathrooms' => $quote->bathrooms,
        'How often' => $frequency,
        'Preferred date' => $quote->preferred_date?->format('D j M Y'),
    ]" />
    <p style="margin:16px 0 0;font-family:Arial,Helvetica,sans-serif;font-size:14px;line-height:1.6;color:#4f5d59;">Need to change something? Just reply to this email{{ $phone ? ' or call us on '.$phone : '' }}.</p>
    <p style="margin:16px 0 0;font-family:Arial,Helvetica,sans-serif;font-size:14px;line-height:1.6;color:#4f5d59;">Didn’t ask for a quote? You can ignore this email.</p>
</x-mail.layout>
