<x-mail.layout
    :title="'Thanks for applying'.($firstName ? ', '.$firstName : '').'.'"
    preheader="We’ve received your application."
    intro="We’ve received your application to work with Maidora. We’ll read it carefully and contact you if your experience and availability suit an opening."
>
    <x-mail.rows heading="What you sent us" :rows="[
        'Availability' => implode(PHP_EOL, $application->availabilityLines()),
        'CV' => $application->cv_path ? 'Attached' : 'Not attached',
    ]" />
    <p style="margin:16px 0 0;font-family:Arial,Helvetica,sans-serif;font-size:14px;line-height:1.6;color:#4f5d59;">We keep applications for {{ $retentionMonths }} months and then delete them, with your CV. You can ask us to delete yours sooner by replying to this email.</p>
    <p style="margin:16px 0 0;font-family:Arial,Helvetica,sans-serif;font-size:14px;line-height:1.6;color:#4f5d59;">Didn’t apply? You can ignore this email.</p>
</x-mail.layout>
