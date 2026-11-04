<x-mail.layout
    :title="$headline"
    :preheader="$intro"
    :intro="$intro"
    :action-url="$adminUrl"
    action-label="Open in the admin"
>
    <x-mail.rows :rows="$rows" />
</x-mail.layout>
