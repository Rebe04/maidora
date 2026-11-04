<?php

namespace App\Http\Controllers\Admin;

use App\Enums\ApplicationStatus;
use App\Http\Controllers\Admin\Concerns\InboxFilters;
use App\Http\Controllers\Controller;
use App\Models\JobApplication;
use App\Models\Note;
use App\Support\Csv;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\Rules\Enum;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ApplicationInboxController extends Controller
{
    use InboxFilters;

    /** How long the CV link on an application's page keeps working. */
    private const CV_LINK_MINUTES = 30;

    public function index(Request $request): Response
    {
        $filters = $this->filters($request);

        return Inertia::render('admin/applications/index', [
            'filters' => $filters,
            'counts' => $this->counts(JobApplication::query(), ApplicationStatus::cases()),
            'statuses' => $this->statuses(ApplicationStatus::cases()),
            'applications' => $this->filtered($filters)->latest()->latest('id')->withCount('notes')
                ->paginate(self::PER_PAGE)->withQueryString()
                ->through(fn (JobApplication $application) => $this->row($application)),
        ]);
    }

    public function show(JobApplication $application): Response
    {
        $application->load(['notes' => fn ($query) => $query->latest()->latest('id')->with('user:id,name')])->loadCount('notes');

        return Inertia::render('admin/applications/show', [
            'application' => [
                ...$this->row($application),
                'availability' => JobApplication::normaliseAvailability($application->availability ?? []),
                'experience' => $application->experience,
                'rightToWork' => $application->right_to_work,
                'hasLicence' => $application->has_licence,
                'policeCheck' => JobApplication::POLICE_CHECK[$application->police_check] ?? $application->police_check,
                'cv' => $application->cv_path ? [
                    'name' => $application->cv_name ?: 'CV',
                    // Signed and short-lived, like the email's link, so a copied URL soon stops working.
                    'url' => URL::temporarySignedRoute('admin.applications.cv', now()->addMinutes(self::CV_LINK_MINUTES), $application),
                ] : null,
                'deletesOn' => $application->created_at->copy()->addMonths(JobApplication::retentionMonths())->toDateString(),
                'sourceUrl' => $this->webUrl($application->source_url),
            ],
            'notes' => $application->notes->map(fn (Note $note) => $note->toAdminArray()),
            'statuses' => $this->statuses(ApplicationStatus::cases()),
            'days' => JobApplication::DAYS,
            'slots' => JobApplication::SLOTS,
        ]);
    }

    public function update(Request $request, JobApplication $application): RedirectResponse
    {
        $data = $request->validate(['status' => ['required', new Enum(ApplicationStatus::class)]]);

        $application->update($data);

        return back()->with('success', "Moved to {$application->status->label()}.");
    }

    public function destroy(JobApplication $application): RedirectResponse
    {
        $application->delete(); // also deletes the CV and the notes

        return to_route('admin.applications.index')->with('success', 'Application deleted, with its CV.');
    }

    public function export(Request $request): StreamedResponse
    {
        $rows = $this->filtered($this->filters($request))->oldest()->oldest('id')->lazy()
            ->map(fn (JobApplication $application) => [
                $application->created_at->format('Y-m-d H:i'),
                $application->name,
                $application->email,
                $application->phone,
                $application->suburb,
                implode('; ', $application->availabilityLines()),
                $application->experience,
                $application->right_to_work,
                $application->has_licence,
                $application->has_car,
                JobApplication::POLICE_CHECK[$application->police_check] ?? $application->police_check,
                $application->cv_path !== null,
                $application->status->label(),
            ]);

        return Csv::download('maidora-applications-'.now()->format('Y-m-d').'.csv', [
            'Received', 'Name', 'Email', 'Phone', 'Suburb', 'Availability', 'Experience',
            'Right to work', 'Driver licence', 'Own car', 'Police check', 'CV attached', 'Status',
        ], $rows);
    }

    /** @return array{status: ?string, search: string} */
    private function filters(Request $request): array
    {
        return [
            'status' => ApplicationStatus::tryFrom((string) $request->query('status'))?->value,
            'search' => mb_substr((string) $request->query('search'), 0, 100),
        ];
    }

    /**
     * @param  array{status: ?string, search: string}  $filters
     * @return Builder<JobApplication>
     */
    private function filtered(array $filters): Builder
    {
        $query = JobApplication::query()->when($filters['status'], fn (Builder $query, string $status) => $query->where('status', $status));

        return $this->search($query, $filters['search'], ['name', 'email', 'phone', 'suburb']);
    }

    /** @return array<string, mixed> */
    private function row(JobApplication $application): array
    {
        return [
            'id' => $application->id,
            'name' => $application->name,
            'email' => $application->email,
            'phone' => $application->phone,
            'suburb' => $application->suburb,
            'status' => $application->status->value,
            'hasCar' => $application->has_car,
            'hasCv' => $application->cv_path !== null,
            'notesCount' => (int) $application->notes_count,
            'createdAt' => $application->created_at->toIso8601String(),
        ];
    }
}
