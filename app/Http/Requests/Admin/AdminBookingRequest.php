<?php

namespace App\Http\Requests\Admin;

use App\Bookings\BookingQuote;
use App\Content\PriceEstimator;
use App\Enums\BookingFrequency;
use App\Support\Settings;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * A booking the team adds: an existing customer or a new one, an existing
 * address or a new one, the job, and either an arrival window (a free team is
 * found) or an exact time and team (checked, and allowed with `override`).
 */
class AdminBookingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            // A quote request is booked once.
            'quote_request_id' => ['nullable', 'integer', Rule::exists('quote_requests', 'id')->whereNull('booking_id')],
            'customer_id' => ['nullable', 'integer', 'exists:customers,id'],
            'name' => ['required_without:customer_id', 'nullable', 'string', 'max:120'],
            'email' => ['required_without:customer_id', 'nullable', 'email', 'max:190'],
            'phone' => ['nullable', 'string', 'max:40'],
            'address_id' => ['nullable', 'integer', Rule::exists('addresses', 'id')->where('customer_id', $this->input('customer_id'))],
            'line1' => ['required_without:address_id', 'nullable', 'string', 'max:150'],
            'line2' => ['nullable', 'string', 'max:150'],
            'suburb' => ['required_without:address_id', 'nullable', 'string', 'max:80'],
            'postcode' => ['nullable', 'string', 'max:10'],
            'access_instructions' => ['nullable', 'string', 'max:500'],
            'parking' => ['nullable', 'string', 'max:200'],
            'pets' => ['nullable', 'string', 'max:200'],
            'service_id' => ['required', 'integer', 'exists:services,id'],
            'bedrooms' => ['required', Rule::in(PriceEstimator::BEDROOMS)],
            'bathrooms' => ['required', Rule::in(PriceEstimator::BATHROOMS)],
            'frequency' => ['required', Rule::enum(BookingFrequency::class)],
            // With a repeating frequency: set up a regular clean from this booking.
            'repeat' => ['boolean'],
            // The hours booked (extras aside); empty books the time suggested for the home.
            'minutes' => BookingQuote::minutesRules($this->input('service_id')),
            'extras' => ['array', 'max:20'],
            'extras.*' => ['integer', 'distinct', Rule::exists('price_extras', 'id')->where('is_published', true)],
            ...self::timeRules(),
            'status' => ['required', Rule::in(['pending', 'confirmed'])],
            // Dollars, booking fee included; empty uses the price for the hours.
            'price' => ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:100000'],
            'customer_notes' => ['nullable', 'string', 'max:2000'],
            // Shows on the cleaner's "My jobs" as a note from the office.
            'crew_note' => ['nullable', 'string', 'max:2000'],
            'notify' => ['boolean'],
        ];
    }

    /**
     * When the job happens: shared with moving a booking.
     *
     * @return array<string, mixed>
     */
    public static function timeRules(): array
    {
        return [
            'date' => ['required', 'date_format:Y-m-d'],
            'mode' => ['required', Rule::in(['window', 'exact'])],
            'window_key' => ['exclude_unless:mode,window', 'required', 'string', Rule::in(array_column(Settings::bookings()['windows'], 'key'))],
            'start_time' => ['exclude_unless:mode,exact', 'required', 'string', 'regex:/^([01]\d|2[0-3]):(00|15|30|45)$/'],
            'crew_id' => ['exclude_unless:mode,exact', 'nullable', 'integer', 'exists:crews,id'],
            'override' => ['boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required_without' => 'Choose a customer, or enter the new customer’s name.',
            'email.required_without' => 'Enter the new customer’s email.',
            'line1.required_without' => 'Choose an address, or enter the street address.',
            'suburb.required_without' => 'Enter the suburb.',
            'address_id.exists' => 'That address belongs to another customer.',
            'quote_request_id.exists' => 'This quote request already has a booking.',
            'extras.*.exists' => 'One of the extras is no longer offered.',
            'window_key.in' => 'That arrival window is no longer offered.',
            'start_time.regex' => 'Use a time on the quarter hour, like 09:00 or 09:30.',
            'minutes.multiple_of' => 'Choose the hours in half-hour steps.',
        ];
    }
}
