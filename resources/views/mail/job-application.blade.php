New job application from the Maidora website

Name:   {!! $application->name !!}
Email:  {!! $application->email !!}
Phone:  {!! $application->phone !!}
Suburb: {!! $application->suburb !!}

Availability
@foreach ($application->availabilityLines() as $line)
- {!! $line !!}
@endforeach

Right to work in Australia: {{ $application->right_to_work ? 'Yes' : 'No' }}
Driver’s licence:           {{ $application->has_licence ? 'Yes' : 'No' }}
Own car:                    {{ $application->has_car ? 'Yes' : 'No' }}
Police check:               {!! \App\Models\JobApplication::POLICE_CHECK[$application->police_check] ?? $application->police_check !!}

Experience:
{!! $application->experience ?: '—' !!}

@if ($cvUrl)
CV: {!! $application->cv_name !!}
Download (sign in to the admin first; the link works for {{ \App\Mail\JobApplicationReceived::CV_LINK_DAYS }} days):
{!! $cvUrl !!}
@else
CV: not attached
@endif

Reply to this email to answer {!! $application->name !!} directly.

{{-- Plain-text email: values are printed raw on purpose, since escaping would turn "Tom & Jerry's" into HTML entities. --}}
