<?php

namespace App\Http\Controllers\Admin;

use App\Enums\BookingStatus;
use App\Http\Controllers\Admin\Concerns\InboxFilters;
use App\Http\Controllers\Controller;
use App\Models\Address;
use App\Models\Booking;
use App\Models\BookingEvent;
use App\Models\BookingSeries;
use App\Models\Customer;
use App\Models\Note;
use App\Models\QuoteRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/** The people who book: their details, addresses, bookings and notes. */
class CustomerController extends Controller
{
    use InboxFilters;

    public function index(Request $request): Response
    {
        $search = mb_substr((string) $request->query('search', ''), 0, 100);
        $customers = $this->search(Customer::query(), $search, ['name', 'email', 'phone'])
            ->withCount([
                'bookings',
                'bookings as upcoming_count' => fn ($query) => $query->holdingSlot()->where('starts_at', '>=', now()),
            ])
            ->orderByDesc('last_booked_at')->orderBy('name')
            ->paginate(self::PER_PAGE)->withQueryString()
            ->through(fn (Customer $customer) => [
                'id' => $customer->id,
                'name' => $customer->name,
                'email' => $customer->email,
                'phone' => $customer->phone,
                'bookings' => $customer->bookings_count,
                'upcoming' => $customer->upcoming_count,
                'lastBookedAt' => $customer->last_booked_at?->toIso8601String(),
            ]);

        return Inertia::render('admin/customers/index', ['customers' => $customers, 'search' => $search]);
    }

    /** Customers matching a name, email or phone, for the "add booking" form. */
    public function lookup(Request $request): JsonResponse
    {
        $term = mb_substr((string) $request->query('q', ''), 0, 100);
        if (mb_strlen(trim($term)) < 2) {
            return response()->json([]);
        }

        return response()->json(
            $this->search(Customer::query(), $term, ['name', 'email', 'phone'])->with('addresses')->orderBy('name')->limit(8)->get()
                ->map(fn (Customer $customer) => self::option($customer)),
        );
    }

    public function show(Customer $customer): Response
    {
        $customer->load([
            'addresses',
            'notes' => fn ($query) => $query->latest()->latest('id')->with('user:id,name'),
        ]);
        $bookings = $customer->bookings()->with('crew:id,name,color')->orderByDesc('starts_at')->limit(50)->get();

        return Inertia::render('admin/customers/show', [
            'customer' => [
                'id' => $customer->id,
                'name' => $customer->name,
                'email' => $customer->email,
                'phone' => $customer->phone,
                'createdAt' => $customer->created_at->toIso8601String(),
                // All of them: the list below shows the latest 50.
                'bookingsCount' => $customer->bookings()->count(),
                // What completed cleans came to (final price, or the price booked where none was set).
                'lifetimeValue' => (int) $customer->bookings()->where('status', BookingStatus::Completed)->sum(DB::raw('coalesce(price_final, price_estimate, 0)')),
                'addresses' => $customer->addresses->map(fn (Address $address) => [
                    'id' => $address->id,
                    'line1' => $address->line1,
                    'line2' => $address->line2,
                    'suburb' => $address->suburb,
                    'postcode' => $address->postcode,
                    'accessInstructions' => $address->access_instructions,
                    'parking' => $address->parking,
                    'pets' => $address->pets,
                    'oneLine' => $address->oneLine(),
                ]),
                'bookings' => $bookings->map(fn (Booking $booking) => [
                    'id' => $booking->id,
                    'reference' => $booking->reference,
                    'startsAt' => $booking->starts_at->toIso8601String(),
                    'windowLabel' => $booking->window_label,
                    'service' => $booking->service_title,
                    'status' => $booking->status->value,
                    'statusLabel' => $booking->status->label(),
                    'crew' => $booking->crew ? ['name' => $booking->crew->name, 'color' => $booking->crew->color] : null,
                    'price' => $booking->price_final ?? $booking->price_estimate,
                ]),
                'series' => $customer->series()->orderByDesc('id')->get()->map(fn (BookingSeries $series) => [
                    'id' => $series->id,
                    'service' => $series->service_title,
                    'frequency' => $series->frequency->label(),
                    'status' => $series->status->label(),
                ]),
            ],
            'notes' => $customer->notes->map(fn (Note $note) => $note->toAdminArray()),
        ]);
    }

    public function update(Request $request, Customer $customer): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:190'],
            'phone' => ['nullable', 'string', 'max:40'],
        ]);
        // Emails are stored lowercase, so compare them that way.
        $data['email'] = Customer::normalizeEmail($data['email']);
        if (Customer::query()->where('email', $data['email'])->whereKeyNot($customer->id)->exists()) {
            return back()->withErrors(['email' => 'Another customer already uses this email.']);
        }

        $customer->update($data);

        return back()->with('success', 'Customer saved.');
    }

    public function updateAddress(Request $request, Customer $customer, Address $address): RedirectResponse
    {
        $address->update($request->validate([
            'line1' => ['required', 'string', 'max:150'],
            'line2' => ['nullable', 'string', 'max:150'],
            'suburb' => ['required', 'string', 'max:80'],
            'postcode' => ['nullable', 'string', 'max:10'],
            'access_instructions' => ['nullable', 'string', 'max:500'],
            'parking' => ['nullable', 'string', 'max:200'],
            'pets' => ['nullable', 'string', 'max:200'],
        ]));

        return back()->with('success', 'Address saved.');
    }

    /** Deletes the customer with their addresses, bookings and notes. */
    public function destroy(Customer $customer): RedirectResponse
    {
        DB::transaction(fn () => $customer->delete());

        return redirect()->route('admin.customers.index')->with('success', 'Customer deleted, with their bookings.');
    }

    /**
     * Removes the customer's personal details but keeps their bookings (dates,
     * services, prices) for the business's records: for a privacy request.
     */
    public function anonymize(Customer $customer): RedirectResponse
    {
        DB::transaction(function () use ($customer) {
            [$name, $email] = [$customer->name, $customer->email];
            $removedEmail = "removed-{$customer->id}@anonymised.invalid";

            $customer->update(['name' => 'Former customer', 'email' => $removedEmail, 'phone' => null]);
            $customer->notes()->delete();
            $customer->addresses()->update(['line1' => 'Address removed', 'line2' => null, 'access_instructions' => null, 'parking' => null, 'pets' => null]);

            $bookingIds = $customer->bookings()->pluck('id');
            $customer->bookings()->each(function (Booking $booking) {
                $booking->notes()->delete();
                // Free text the team or the customer typed may name or describe them.
                $booking->update(['customer_notes' => null, 'source_url' => null, 'utm' => null, 'cancel_reason' => null, 'attention_reason' => null]);
                $booking->events()->get()->each(function (BookingEvent $event) {
                    $data = $event->data ?? [];
                    unset($data['reason'], $data['reasons']);
                    $event->update(['data' => $data === [] ? null : $data]);
                });
            });

            // Other customers' bookings may mention them ("Overlaps with Ana Smith…"), in their history and attention notes.
            if (trim($name) !== '') {
                // The whole name only, not part of a longer word ("Li" must not touch "Lisa").
                $pattern = '/(?<![\p{L}\p{N}])'.preg_quote($name, '/').'(?![\p{L}\p{N}])/u';
                $scrub = function (mixed $value) use (&$scrub, $pattern): mixed {
                    return is_array($value) ? array_map($scrub, $value) : (is_string($value) ? (string) preg_replace($pattern, 'a former customer', $value) : $value);
                };
                // LIKE with its wildcards escaped; JSON may store the name escaped (SQLite) or as is (MySQL).
                $like = fn (string $text) => '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $text).'%';
                $escaped = trim((string) json_encode($name), '"');

                BookingEvent::query()->whereNotIn('booking_id', $bookingIds)
                    ->where(fn ($query) => $query->whereRaw("data like ? escape '!'", [$like($name)])->orWhereRaw("data like ? escape '!'", [$like($escaped)]))
                    ->get()
                    ->each(fn (BookingEvent $event) => $event->update(['data' => $scrub($event->data)]));
                Booking::query()->whereNotIn('id', $bookingIds)->whereRaw("attention_reason like ? escape '!'", [$like($name)])->get()
                    ->each(fn (Booking $booking) => $booking->update(['attention_reason' => $scrub($booking->attention_reason)]));
            }

            // Their quote requests too, including the one a booking was made from.
            QuoteRequest::query()
                ->where(fn ($query) => $query->where('email', $email)->orWhereIn('booking_id', $bookingIds))
                ->update(['name' => 'Former customer', 'email' => $removedEmail, 'phone' => null, 'priorities' => null, 'source_url' => null, 'utm' => null]);
        });

        return back()->with('success', 'Personal details removed. The bookings are kept without them.');
    }

    /**
     * A customer as the "add booking" form lists them.
     *
     * @return array{id: int, name: string, email: string, phone: ?string, addresses: list<array{id: int, oneLine: string}>}
     */
    public static function option(Customer $customer): array
    {
        return [
            'id' => $customer->id,
            'name' => $customer->name,
            'email' => $customer->email,
            'phone' => $customer->phone,
            'addresses' => $customer->addresses->map(fn (Address $address) => ['id' => $address->id, 'oneLine' => $address->oneLine()])->values()->all(),
        ];
    }
}
