<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreJobApplicationRequest;
use App\Mail\ApplicationReceivedConfirmation;
use App\Mail\JobApplicationReceived;
use App\Models\JobApplication;
use App\Support\ConfirmationLimiter;
use App\Support\Settings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class JobApplicationController extends Controller
{
    public function store(StoreJobApplicationRequest $request): RedirectResponse
    {
        $cv = $request->file('cv');
        // Random file name on the private disk; the original name is kept only for the download.
        $cvPath = $cv ? ($cv->store('applications', JobApplication::CV_DISK) ?: throw new RuntimeException('The CV could not be stored.')) : null;

        try {
            // Saved first, so an application is never lost if the notification email fails.
            $application = JobApplication::create([
                ...$request->safe()->only(['name', 'email', 'phone', 'suburb', 'experience', 'police_check']),
                'availability' => JobApplication::normaliseAvailability($request->validated('availability')),
                'right_to_work' => $request->boolean('right_to_work'),
                'has_licence' => $request->boolean('has_licence'),
                'has_car' => $request->boolean('has_car'),
                'cv_path' => $cvPath,
                'cv_name' => $cv ? $this->cvName($cv, $cvPath) : null,
                'source_url' => $request->headers->get('referer'),
            ]);
        } catch (Throwable $e) {
            // No orphaned CVs: a file is only kept alongside its application.
            if ($cvPath) {
                Storage::disk(JobApplication::CV_DISK)->delete($cvPath);
            }

            throw $e;
        }

        $recipients = Settings::recipients('application');

        if ($recipients !== []) {
            Mail::to($recipients)->queue(new JobApplicationReceived($application));
        }

        if (Settings::forms()['application']['confirmation'] && ConfirmationLimiter::allows($application->email)) {
            Mail::to($application->email, $application->name)->queue(new ApplicationReceivedConfirmation($application));
        }

        return back()->with('success', 'Thanks! Your application is on its way.');
    }

    /**
     * The name the owner downloads the CV as: the applicant's file name, but with the
     * extension of the stored file (guessed from its content), so "cv.pdf.exe" can't pass.
     */
    private function cvName(UploadedFile $cv, string $storedPath): string
    {
        $stem = (string) preg_replace('/[\x00-\x1F\x7F\/\\\\]+/', ' ', pathinfo($cv->getClientOriginalName(), PATHINFO_FILENAME));
        $stem = trim(Str::limit(trim($stem), 100, '')) ?: 'CV';

        return $stem.'.'.pathinfo($storedPath, PATHINFO_EXTENSION);
    }
}
