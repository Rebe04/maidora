New message from the Maidora website

Topic: {!! $contactMessage->topic !!}

{!! $contactMessage->message !!}

Contact
Name:  {!! $contactMessage->name !!}
Email: {!! $contactMessage->email !!}
Phone: {!! $contactMessage->phone ?? '—' !!}

Reply to this email to answer {!! $contactMessage->name !!} directly.

{{-- Plain-text email: values are printed raw on purpose, since escaping would turn "Tom & Jerry's" into HTML entities. --}}
