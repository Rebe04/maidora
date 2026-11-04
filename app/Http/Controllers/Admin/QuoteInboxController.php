<?php

namespace App\Http\Controllers\Admin;

use App\Enums\QuoteStatus;
use App\Enums\UserRole;
use App\Http\Controllers\Admin\Concerns\InboxFilters;
use App\Http\Controllers\Controller;
use App\Models\Note;
use App\Models\QuoteRequest;
use App\Models\Service;
use App\Support\Csv;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Enum;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class QuoteInboxController extends Controller
{
    use InboxFilters;

    /** Statuses with a board column; spam is only listed. */
    private const BOARD = [QuoteStatus::New, QuoteStatus::Contacted, QuoteStatus::Quoted, QuoteStatus::Won, QuoteStatus::Lost];

    /** Cards per board column (the most recent). */
    private const BOARD_LIMIT = 50;

    public function index(Request $request): Response
    {
        $filters = $this->filters($request);
        // The list/board choice is remembered for the session, so links back here keep it.
        $view = in_array($request->query('view'), ['list', 'board'], true) ? $request->query('view') : $request->session()->get('inbox.quotes.view', 'list');
        $request->session()->put('inbox.quotes.view', $view);
        $titles = $this->serviceTitles();

        $props = [
            'view' => $view,
            'filters' => $filters,
            'counts' => $this->counts(QuoteRequest::query(), QuoteStatus::cases()),
            'services' => collect($titles)->map(fn (string $title, string $slug) => ['value' => $slug, 'label' => $title])->values(),
            'statuses' => $this->statuses(QuoteStatus::cases()),
            'team' => $this->team(),
        ];

        if ($view === 'board') {
            $props['board'] = collect(self::BOARD)->map(fn (QuoteStatus $status) => [
                'status' => $status->value,
                'label' => $status->label(),
                'total' => $this->filtered($filters, withStatus: false)->where('status', $status)->count(),
                'items' => $this->filtered($filters, withStatus: false)->where('status', $status)
                    ->latest()->latest('id')->take(self::BOARD_LIMIT)->with('assignee:id,name')->withCount('notes')->get()
                    ->map(fn (QuoteRequest $quote) => $this->row($quote, $titles)),
            ]);
        } else {
            $props['quotes'] = $this->filtered($filters)->latest()->latest('id')->with('assignee:id,name')->withCount('notes')
                ->paginate(self::PER_PAGE)->withQueryString()
                ->through(fn (QuoteRequest $quote) => $this->row($quote, $titles));
        }

        return Inertia::render('admin/quotes/index', $props);
    }

    public function show(QuoteRequest $quote): Response
    {
        $quote->load(['assignee:id,name', 'notes' => fn ($query) => $query->latest()->latest('id')->with('user:id,name')]);
        $quote->loadCount('notes');

        return Inertia::render('admin/quotes/show', [
            'quote' => [
                ...$this->row($quote, $this->serviceTitles()),
                'frequency' => $quote->frequency,
                'bedrooms' => $quote->bedrooms,
                'bathrooms' => $quote->bathrooms,
                'priorities' => $quote->priorities,
                'assignedTo' => $quote->assigned_to,
                'statusChangedAt' => $quote->status_changed_at?->toIso8601String(),
                'sourceUrl' => $this->webUrl($quote->source_url),
                'utm' => $quote->utm,
                // The booking made from it ("Create booking" otherwise).
                'bookingId' => $quote->booking_id,
            ],
            'notes' => $quote->notes->map(fn (Note $note) => $note->toAdminArray()),
            'statuses' => $this->statuses(QuoteStatus::cases()),
            'team' => $this->team(),
        ]);
    }

    public function update(Request $request, QuoteRequest $quote): RedirectResponse
    {
        $data = $request->validate([
            'status' => ['sometimes', 'required', new Enum(QuoteStatus::class)],
            // Entered in dollars, stored in cents.
            'estimated_value' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:1000000'],
            'assigned_to' => ['sometimes', 'nullable', 'integer', Rule::exists('users', 'id')->whereIn('role', array_map(fn (UserRole $role) => $role->value, UserRole::staff()))],
        ]);

        if (array_key_exists('estimated_value', $data)) {
            $data['estimated_value'] = $data['estimated_value'] === null ? null : (int) round((float) $data['estimated_value'] * 100);
        }

        $quote->update($data);

        return back()->with('success', array_keys($data) === ['status']
            ? "Moved to {$quote->status->label()}."
            : 'Quote request updated.');
    }

    public function destroy(QuoteRequest $quote): RedirectResponse
    {
        $quote->delete();

        return to_route('admin.quotes.index')->with('success', 'Quote request deleted.');
    }

    public function export(Request $request): StreamedResponse
    {
        $titles = $this->serviceTitles();
        $rows = $this->filtered($this->filters($request))->oldest()->oldest('id')->with('assignee:id,name')->lazy()
            ->map(fn (QuoteRequest $quote) => [
                $quote->created_at->format('Y-m-d H:i'),
                $quote->name,
                $quote->email,
                $quote->phone,
                $quote->suburb,
                $quote->serviceLabel($titles),
                $quote->bedrooms,
                $quote->bathrooms,
                $quote->frequency,
                $quote->preferred_date?->format('Y-m-d'),
                $quote->priorities,
                $quote->status->label(),
                $quote->estimated_value === null ? null : number_format($quote->estimated_value / 100, 2, '.', ''),
                $quote->assignee?->name,
                $quote->source_url,
                $quote->utm['utm_source'] ?? null,
                $quote->utm['utm_medium'] ?? null,
                $quote->utm['utm_campaign'] ?? null,
            ]);

        return Csv::download('maidora-quotes-'.now()->format('Y-m-d').'.csv', [
            'Received', 'Name', 'Email', 'Phone', 'Suburb', 'Service', 'Bedrooms', 'Bathrooms', 'Frequency',
            'Preferred date', 'Priorities', 'Status', 'Estimated value (AUD)', 'Assigned to', 'Sent from',
            'UTM source', 'UTM medium', 'UTM campaign',
        ], $rows);
    }

    /** @return array{status: ?string, service: ?string, assigned: ?string, search: string} */
    private function filters(Request $request): array
    {
        $service = (string) $request->query('service');
        $assigned = (string) $request->query('assigned');

        return [
            'status' => QuoteStatus::tryFrom((string) $request->query('status'))?->value,
            'service' => $service !== '' ? $service : null,
            // 'me', 'none' or a user id.
            'assigned' => in_array($assigned, ['me', 'none'], true) || ctype_digit($assigned) ? $assigned : null,
            'search' => mb_substr((string) $request->query('search'), 0, 100),
        ];
    }

    /**
     * @param  array{status: ?string, service: ?string, assigned: ?string, search: string}  $filters
     * @return Builder<QuoteRequest>
     */
    private function filtered(array $filters, bool $withStatus = true): Builder
    {
        $query = QuoteRequest::query()
            ->when($withStatus && $filters['status'], fn (Builder $query) => $query->where('status', $filters['status']))
            ->when($filters['service'], fn (Builder $query, string $service) => $query->where('service', $service))
            ->when($filters['assigned'], fn (Builder $query, string $assigned) => match ($assigned) {
                'me' => $query->where('assigned_to', auth()->id()),
                'none' => $query->whereNull('assigned_to'),
                default => $query->where('assigned_to', (int) $assigned),
            });

        return $this->search($query, $filters['search'], ['name', 'email', 'phone', 'suburb']);
    }

    /** @return array<string, string> */
    private function serviceTitles(): array
    {
        return Service::query()->orderBy('sort_order')->pluck('title', 'slug')->all();
    }

    /**
     * @param  array<string, string>  $titles
     * @return array<string, mixed>
     */
    private function row(QuoteRequest $quote, array $titles): array
    {
        return [
            'id' => $quote->id,
            'name' => $quote->name,
            'email' => $quote->email,
            'phone' => $quote->phone,
            'suburb' => $quote->suburb,
            'service' => $quote->serviceLabel($titles),
            'status' => $quote->status->value,
            'estimatedValue' => $quote->estimated_value,
            'assignee' => $quote->assignee?->name,
            'preferredDate' => $quote->preferred_date?->toDateString(),
            'notesCount' => (int) $quote->notes_count,
            'createdAt' => $quote->created_at->toIso8601String(),
        ];
    }
}
