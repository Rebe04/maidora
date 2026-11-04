<?php

namespace App\Http\Controllers\Admin;

use App\Enums\ApplicationStatus;
use App\Enums\BookingStatus;
use App\Enums\MessageStatus;
use App\Enums\QuoteStatus;
use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\ContactMessage;
use App\Models\Crew;
use App\Models\JobApplication;
use App\Models\QuoteRequest;
use App\Models\Service;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class AdminDashboardController extends Controller
{
    /** Days in the requests chart. */
    private const TREND_DAYS = 30;

    /** Items in "Recent activity". */
    private const RECENT = 8;

    public function __invoke(): Response
    {
        // Timestamps are stored in the app's timezone (Adelaide), so "today" and "this month" are the business's.
        $today = CarbonImmutable::today();
        $monthStart = $today->startOfMonth();

        return Inertia::render('admin/dashboard', [
            'stats' => [
                'newQuotes' => QuoteRequest::where('status', QuoteStatus::New)->count(),
                'newMessages' => ContactMessage::where('status', MessageStatus::New)->count(),
                'newApplications' => JobApplication::where('status', ApplicationStatus::New)->count(),
                // Spam is left out here and in the chart, as in the pipeline.
                'quotesThisMonth' => QuoteRequest::where('status', '!=', QuoteStatus::Spam)->where('created_at', '>=', $monthStart)->count(),
                // In cents: estimated values of the requests won this month.
                'wonThisMonth' => (int) QuoteRequest::where('status', QuoteStatus::Won)->where('status_changed_at', '>=', $monthStart)->sum('estimated_value'),
                'wonCountThisMonth' => QuoteRequest::where('status', QuoteStatus::Won)->where('status_changed_at', '>=', $monthStart)->count(),
                // Requests still being worked on, and what they are worth so far.
                'openValue' => (int) QuoteRequest::whereIn('status', [QuoteStatus::Contacted, QuoteStatus::Quoted])->sum('estimated_value'),
            ],
            'bookings' => $this->bookings($today),
            'trend' => $this->trend($today),
            'pipeline' => $this->pipeline(),
            'recent' => $this->recent(),
        ]);
    }

    /**
     * Today's jobs and what needs doing; null until the business has teams or bookings.
     *
     * @return array{today: list<array<string, mixed>>, pending: int, attention: int, weekCount: int, weekValue: int}|null
     */
    private function bookings(CarbonImmutable $today): ?array
    {
        if (! Crew::query()->exists() && ! Booking::query()->exists()) {
            return null;
        }

        $weekStart = $today->startOfWeek(CarbonImmutable::MONDAY);
        $week = Booking::query()
            ->whereIn('status', [BookingStatus::Confirmed, BookingStatus::Completed])
            ->where('starts_at', '>=', $weekStart)
            ->where('starts_at', '<', $weekStart->addWeek());

        return [
            // Done ones stay on the list (as done), like on the run sheet.
            'today' => Booking::query()->whereIn('status', [BookingStatus::Pending, BookingStatus::Confirmed, BookingStatus::Completed])
                ->where('starts_at', '>=', $today)->where('starts_at', '<', $today->addDay())
                ->with(['customer:id,name', 'address:id,suburb', 'crew:id,name,color'])
                ->orderBy('starts_at')->orderBy('id')
                ->get()
                ->map(fn (Booking $booking) => [
                    'id' => $booking->id,
                    'startsAt' => $booking->starts_at->toIso8601String(),
                    'customerName' => $booking->customer->name,
                    'suburb' => $booking->address->suburb,
                    'crew' => $booking->crew ? ['name' => $booking->crew->name, 'color' => $booking->crew->color] : null,
                    'status' => $booking->status->value,
                    'needsAttention' => $booking->needs_attention,
                ])
                ->all(),
            'pending' => Booking::query()->where('status', BookingStatus::Pending)->count(),
            'attention' => Booking::query()->holdingSlot()->where('needs_attention', true)->count(),
            'weekCount' => (clone $week)->count(),
            // In cents: what was charged, or the price booked until then.
            'weekValue' => (int) (clone $week)->sum(DB::raw('coalesce(price_final, price_estimate, 0)')),
        ];
    }

    /**
     * Quote requests per day for the last 30 days, oldest first; days without any are 0.
     *
     * @return list<array{date: string, count: int}>
     */
    private function trend(CarbonImmutable $today): array
    {
        $from = $today->subDays(self::TREND_DAYS - 1);
        $perDay = QuoteRequest::where('status', '!=', QuoteStatus::Spam)->where('created_at', '>=', $from)->pluck('created_at')
            ->countBy(fn ($createdAt) => $createdAt->toDateString());

        return collect(range(0, self::TREND_DAYS - 1))
            ->map(function (int $offset) use ($from, $perDay) {
                $date = $from->addDays($offset)->toDateString();

                return ['date' => $date, 'count' => (int) ($perDay[$date] ?? 0)];
            })
            ->all();
    }

    /**
     * How many requests sit at each step of the pipeline (spam left out).
     *
     * @return list<array{status: string, label: string, count: int}>
     */
    private function pipeline(): array
    {
        $counts = QuoteRequest::query()->toBase()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');

        return collect(QuoteStatus::cases())
            ->reject(fn (QuoteStatus $status) => $status === QuoteStatus::Spam)
            ->map(fn (QuoteStatus $status) => ['status' => $status->value, 'label' => $status->label(), 'count' => (int) ($counts[$status->value] ?? 0)])
            ->values()
            ->all();
    }

    /**
     * The latest arrivals across the three inboxes, newest first.
     *
     * @return Collection<int, array{type: string, id: int, name: string, summary: string, isNew: bool, createdAt: string, url: string}>
     */
    private function recent(): Collection
    {
        $titles = Service::query()->pluck('title', 'slug')->all();

        $quotes = QuoteRequest::latest()->latest('id')->take(self::RECENT)->get()->map(fn (QuoteRequest $quote) => [
            'type' => 'quote',
            'id' => $quote->id,
            'name' => $quote->name,
            'summary' => "{$quote->serviceLabel($titles)} · {$quote->suburb}",
            'isNew' => $quote->status === QuoteStatus::New,
            'createdAt' => $quote->created_at->toIso8601String(),
            'at' => $quote->created_at->getTimestamp(),
            'url' => route('admin.quotes.show', $quote),
        ]);
        $messages = ContactMessage::latest()->latest('id')->take(self::RECENT)->get()->map(fn (ContactMessage $message) => [
            'type' => 'message',
            'id' => $message->id,
            'name' => $message->name,
            'summary' => $message->topic,
            'isNew' => $message->status === MessageStatus::New,
            'createdAt' => $message->created_at->toIso8601String(),
            'at' => $message->created_at->getTimestamp(),
            'url' => route('admin.messages.show', $message),
        ]);
        $applications = JobApplication::latest()->latest('id')->take(self::RECENT)->get()->map(fn (JobApplication $application) => [
            'type' => 'application',
            'id' => $application->id,
            'name' => $application->name,
            'summary' => "Job application · {$application->suburb}",
            'isNew' => $application->status === ApplicationStatus::New,
            'createdAt' => $application->created_at->toIso8601String(),
            'at' => $application->created_at->getTimestamp(),
            'url' => route('admin.applications.show', $application),
        ]);

        // By timestamp: ISO strings carry the offset, which changes with daylight saving.
        return $quotes->concat($messages)->concat($applications)
            ->sortByDesc('at')
            ->take(self::RECENT)
            ->map(fn (array $item) => collect($item)->except('at')->all())
            ->values();
    }
}
