<?php

namespace App\Http\Controllers;

use App\Bookings\Availability;
use App\Bookings\BookingDraft;
use App\Bookings\BookingPlacer;
use App\Bookings\BookingQuote;
use App\Bookings\SlotTaken;
use App\Content\PriceEstimator;
use App\Enums\BookingFrequency;
use App\Enums\BookingSource;
use App\Enums\BookingStatus;
use App\Events\Bookings\BookingCreated;
use App\Http\Requests\StoreBookingRequest;
use App\Models\Address;
use App\Models\Booking;
use App\Models\Customer;
use App\Models\QuoteRequest;
use App\Models\Service;
use App\Support\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rule;

/** The public booking wizard's data and its submission (the page itself renders through `PageController::book`). */
class BookingController extends Controller
{
    /** Pending requests one address may hold at once: the form can't fill the calendar with someone else's name. */
    private const PENDING_PER_EMAIL = 3;

    /** Bookings one connection may make a day. */
    private const PER_IP_PER_DAY = 5;

    /** Bookings made for one email address a day, whatever their status (auto-confirm included). */
    private const PER_EMAIL_PER_DAY = 3;

    /** The same words for every limit, so they say nothing about anyone's bookings. */
    private const LIMITED = 'We can’t take this booking online right now. Please call or email us and we’ll book it for you.';

    /**
     * The bookable days and, with a month, which arrival windows are free for a clean this
     * long (the hours chosen, or those suggested for the home, plus extras).
     * Never says which team (or anything else about other bookings).
     */
    public function availability(Request $request): JsonResponse
    {
        $data = $request->validate([
            'service_id' => ['required', 'integer', Rule::exists('services', 'id')->where('is_bookable', true)->where('is_published', true)],
            'bedrooms' => ['required', Rule::in(PriceEstimator::BEDROOMS)],
            'bathrooms' => ['required', Rule::in(PriceEstimator::BATHROOMS)],
            'frequency' => ['required', Rule::enum(BookingFrequency::class)],
            'minutes' => BookingQuote::minutesRules($request->input('service_id')),
            'extras' => ['array', 'max:20'],
            'extras.*' => ['integer'],
            'month' => ['nullable', 'date_format:Y-m'],
        ]);
        $quote = BookingQuote::for(Service::query()->findOrFail($data['service_id']), $data['bedrooms'], $data['bathrooms'], $data['frequency'], array_map('intval', $data['extras'] ?? []), $data['minutes'] ?? null);
        $availability = Availability::make();
        $first = $availability->earliestStart()->startOfDay();
        $last = $availability->lastDate();

        $days = null;
        if (isset($data['month'])) {
            $month = CarbonImmutable::createFromFormat('!Y-m', $data['month']);
            $days = collect($availability->days($month->max($first), $month->endOfMonth()->min($last), $quote->minutes))
                ->map(fn (array $windows) => array_keys(array_filter($windows)))
                ->all();
        }

        // Prices come with the page (`wizard.services.*.prices`); this only says when the job fits.
        return response()->json([
            'first' => $first->toDateString(),
            'last' => $last->toDateString(),
            'days' => $days,
        ]);
    }

    public function store(StoreBookingRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $email = mb_strtolower(trim($data['email']));

        // Counted only once a booking is made: a time someone else just took costs nothing.
        $ipKey = 'booking-ip:'.sha1((string) $request->ip());
        $emailKey = 'booking-email:'.sha1($email);
        $pending = Booking::query()->where('status', BookingStatus::Pending)
            ->whereHas('customer', fn ($query) => $query->where('email', $email))->count();
        if ($pending >= self::PENDING_PER_EMAIL
            || RateLimiter::tooManyAttempts($ipKey, self::PER_IP_PER_DAY)
            || RateLimiter::tooManyAttempts($emailKey, self::PER_EMAIL_PER_DAY)) {
            return back()->withErrors(['form' => self::LIMITED]);
        }

        $service = Service::query()->findOrFail($data['service_id']);
        // Only recurring services ask how often.
        $frequency = $service->asks_frequency ? BookingFrequency::from($data['frequency']) : BookingFrequency::Once;
        $customer = $this->customerFor($email, $data);
        // Stored in a 500-character column; a long tracking link mustn't fail the booking.
        $referer = ($referer = $request->headers->get('referer')) === null ? null : mb_substr($referer, 0, 500);
        $settings = Settings::bookings();

        $draft = new BookingDraft(
            customer: $customer,
            address: $this->addressFor($customer, $data),
            service: $service,
            serviceTitle: $service->title,
            bedrooms: $data['bedrooms'],
            bathrooms: $data['bathrooms'],
            frequency: $frequency,
            quote: BookingQuote::for($service, $data['bedrooms'], $data['bathrooms'], $frequency->value, $data['extras'] ?? [], $data['minutes'] ?? null),
            date: CarbonImmutable::parse($data['date']),
            windowKey: $data['window_key'],
            status: $settings['auto_confirm'] ? BookingStatus::Confirmed : BookingStatus::Pending,
            source: BookingSource::Online,
            customerNotes: $data['customer_notes'] ?? null,
            sourceUrl: $referer,
            utm: QuoteRequest::utmFrom($referer),
        );

        try {
            $booking = BookingPlacer::make()->place($draft);
        } catch (SlotTaken) {
            return back()->withErrors(['window_key' => 'Sorry, that time has just been taken. Please choose another.']);
        }

        RateLimiter::hit($ipKey, 86_400);
        RateLimiter::hit($emailKey, 86_400);
        BookingCreated::dispatch($booking, 'customer', true);

        return back()->with('success', $booking->status === BookingStatus::Confirmed
            ? "Booking {$booking->reference} confirmed."
            : "Booking {$booking->reference} requested.");
    }

    /**
     * The customer with this email, as they are, or a new one (two first bookings at once for the
     * same new address both end up with the one customer).
     *
     * @param  array<string, mixed>  $data
     */
    private function customerFor(string $email, array $data): Customer
    {
        if ($customer = Customer::findByEmail($email)) {
            return $customer;
        }

        try {
            return Customer::query()->create(['name' => $data['name'], 'email' => $email, 'phone' => $data['phone']]);
        } catch (UniqueConstraintViolationException $exception) {
            return Customer::findByEmail($email) ?? throw $exception;
        }
    }

    /**
     * One of the customer's addresses when it's the same place and nothing typed would change it;
     * otherwise a new one. A visitor can type anyone's email, so an existing customer's details
     * are never overwritten from here.
     *
     * @param  array<string, mixed>  $data
     */
    private function addressFor(Customer $customer, array $data): Address
    {
        $area = StoreBookingRequest::area($data['suburb']);
        $fields = [
            'line1' => $data['line1'],
            'line2' => $data['line2'] ?? null,
            'suburb' => $area?->suburb ?? $data['suburb'],
            'postcode' => $data['postcode'],
            'access_instructions' => $data['access_instructions'] ?? null,
            'parking' => $data['parking'] ?? null,
            'pets' => $data['pets'] ?? null,
        ];

        $same = $customer->addresses()->get()->first(function (Address $address) use ($fields) {
            if (! $address->isSamePlace($fields)) {
                return false;
            }
            foreach (['access_instructions', 'parking', 'pets'] as $key) {
                $typed = trim((string) $fields[$key]);
                if ($typed !== '' && $typed !== trim((string) $address->{$key})) {
                    return false;
                }
            }

            return true;
        });

        return $same ?? $customer->addresses()->create($fields);
    }
}
