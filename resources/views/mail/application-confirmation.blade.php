Thanks for applying{!! $firstName ? ', '.$firstName : '' !!}.

We’ve received your application to work with Maidora. We’ll read it carefully and contact you if your experience and availability suit an opening.

Your availability
@foreach ($application->availabilityLines() as $line)
- {!! $line !!}
@endforeach

CV: {{ $application->cv_path ? 'attached' : 'not attached' }}

We keep applications for {{ $retentionMonths }} months and then delete them, with your CV. You can ask us to delete yours sooner by replying to this email.
Didn’t apply? You can ignore this email.

{!! $businessName !!}

{{-- Plain-text email: values are printed raw on purpose, since escaping would turn "Tom & Jerry's" into HTML entities. --}}
