<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\JobApplication;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class JobApplicationController extends Controller
{
    /** Downloads an applicant's CV: staff only, through the signed link in the notification email. */
    public function cv(JobApplication $application): StreamedResponse
    {
        $disk = Storage::disk(JobApplication::CV_DISK);

        abort_unless($application->cv_path && $disk->exists($application->cv_path), 404);

        return $disk->download($application->cv_path, $application->cv_name ?: 'cv.'.pathinfo($application->cv_path, PATHINFO_EXTENSION));
    }
}
