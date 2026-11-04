<x-mail.layout
    :title="$headline"
    :preheader="$intro"
    :intro="$intro"
    :action-url="$action['url'] ?? null"
    :action-label="$action['label'] ?? null"
>
    <x-mail.rows heading="Your booking" :rows="$rows" />
    @if ($note)
        <p style="margin:16px 0 0;font-family:Arial,Helvetica,sans-serif;font-size:14px;line-height:1.6;color:#4f5d59;">{!! nl2br(e($note)) !!}</p>
    @endif
    <p style="margin:16px 0 0;font-family:Arial,Helvetica,sans-serif;font-size:14px;line-height:1.6;color:#4f5d59;">Questions? Just reply to this email{{ $phone ? ' or call us on '.$phone : '' }}.</p>
</x-mail.layout>
