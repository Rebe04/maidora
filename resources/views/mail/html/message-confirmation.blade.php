<x-mail.layout
    :title="'Thanks'.($firstName ? ', '.$firstName : '').'. Your message is on its way.'"
    preheader="We’ve received your message and will reply soon."
    intro="We’ve received your message and will reply as soon as we can."
>
    <x-mail.rows :rows="['Topic' => $contactMessage->topic]" />
    <p style="margin:16px 0 0;font-family:Arial,Helvetica,sans-serif;font-size:14px;line-height:1.6;color:#4f5d59;">Anything to add? Just reply to this email.</p>
    <p style="margin:16px 0 0;font-family:Arial,Helvetica,sans-serif;font-size:14px;line-height:1.6;color:#4f5d59;">Didn’t send us a message? You can ignore this email.</p>
</x-mail.layout>
