<x-mail.layout
    title="New quote request"
    :preheader="$quote->serviceLabel().' in '.$quote->suburb"
    :intro="$quote->name.' asked for a quote from the website.'"
    :action-url="$adminUrl"
    action-label="Open in Maidora admin"
>
    <x-mail.rows heading="What they asked for" :rows="[
        'Service' => $quote->serviceLabel(),
        'Suburb' => $quote->suburb,
        'Bedrooms' => $quote->bedrooms,
        'Bathrooms' => $quote->bathrooms,
        'How often' => $frequency,
        'Preferred date' => $quote->preferred_date?->format('D j M Y'),
        'Priorities' => $quote->priorities,
    ]" />
    <x-mail.rows heading="Contact" :rows="[
        'Name' => $quote->name,
        'Email' => $quote->email,
        'Phone' => $quote->phone,
    ]" />
    <p style="margin:16px 0 0;font-family:Arial,Helvetica,sans-serif;font-size:14px;line-height:1.6;color:#4f5d59;">Reply to this email to answer {{ $quote->name }} directly.</p>
</x-mail.layout>
