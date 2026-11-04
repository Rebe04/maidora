<x-mail.layout
    title="New message"
    :preheader="$contactMessage->topic.' from '.$contactMessage->name"
    :intro="$contactMessage->name.' sent a message from the Contact page.'"
    :action-url="$adminUrl"
    action-label="Open in Maidora admin"
>
    <p style="margin:0;font-family:Arial,Helvetica,sans-serif;font-size:16px;line-height:1.6;color:#1d2b28;">{!! nl2br(e($contactMessage->message)) !!}</p>
    <x-mail.rows heading="Details" :rows="[
        'Topic' => $contactMessage->topic,
        'Name' => $contactMessage->name,
        'Email' => $contactMessage->email,
        'Phone' => $contactMessage->phone,
    ]" />
    <p style="margin:16px 0 0;font-family:Arial,Helvetica,sans-serif;font-size:14px;line-height:1.6;color:#4f5d59;">Reply to this email to answer {{ $contactMessage->name }} directly.</p>
</x-mail.layout>
