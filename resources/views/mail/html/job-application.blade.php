<x-mail.layout
    title="New job application"
    :preheader="$application->name.' from '.$application->suburb"
    :intro="$application->name.' applied on the Join Our Team page.'"
    :action-url="$adminUrl"
    action-label="Open in Maidora admin"
>
    <x-mail.rows heading="About them" :rows="[
        'Name' => $application->name,
        'Email' => $application->email,
        'Phone' => $application->phone,
        'Suburb' => $application->suburb,
        'Right to work in Australia' => $application->right_to_work ? 'Yes' : 'No',
        'Driver licence' => $application->has_licence ? 'Yes' : 'No',
        'Own car' => $application->has_car ? 'Yes' : 'No',
        'Police check' => $policeCheck,
        'Availability' => implode(PHP_EOL, $application->availabilityLines()),
        'Experience' => $application->experience,
    ]" />
    @if ($cvUrl)
        <p style="margin:16px 0 0;font-family:Arial,Helvetica,sans-serif;font-size:14px;line-height:1.6;color:#4f5d59;">CV: <a href="{{ $cvUrl }}" style="color:#1f7a6c;">{{ $application->cv_name ?: 'Download' }}</a> (sign in to the admin first; the link works for {{ $cvLinkDays }} days).</p>
    @else
        <p style="margin:16px 0 0;font-family:Arial,Helvetica,sans-serif;font-size:14px;line-height:1.6;color:#4f5d59;">No CV attached.</p>
    @endif
    <p style="margin:16px 0 0;font-family:Arial,Helvetica,sans-serif;font-size:14px;line-height:1.6;color:#4f5d59;">Reply to this email to answer {{ $application->name }} directly.</p>
</x-mail.layout>
