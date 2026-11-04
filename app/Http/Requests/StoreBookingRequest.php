<?php

namespace App\Http\Requests;

use App\Bookings\BookingQuote;
use App\Content\PriceEstimator;
use App\Enums\BookingFrequency;
use App\Http\Requests\Concerns\SingleLineInput;
use App\Models\ServiceArea;
use App\Support\Settings;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** A booking made on the website (`/book`). Its time is checked again when it's placed. */
class StoreBookingRequest extends FormRequest
{
    use SingleLineInput;

    protected function prepareForValidation(): void
    {
        $this->singleLine(['name', 'email', 'phone', 'suburb', 'line1', 'line2', 'postcode']);
    }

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
            'service_id' => ['required', 'integer', Rule::exists('services', 'id')->where('is_bookable', true)->where('is_published', true)],
            'suburb' => ['required', 'string', 'max:80', function (string $attribute, mixed $value, Closure $fail) {
                if (self::area((string) $value) === null) {
                    $fail('We don’t clean in that suburb yet. Request a quote and we’ll let you know if we can help.');
                }
            }],
            'bedrooms' => ['required', Rule::in(PriceEstimator::BEDROOMS)],
            'bathrooms' => ['required', Rule::in(PriceEstimator::BATHROOMS)],
            'frequency' => ['required', Rule::enum(BookingFrequency::class)],
            // The hours booked (extras aside); empty books the time suggested for the home.
            'minutes' => BookingQuote::minutesRules($this->input('service_id')),
            'extras' => ['array', 'max:20'],
            'extras.*' => ['integer', 'distinct', Rule::exists('price_extras', 'id')->where('is_published', true)],
            'date' => ['required', 'date_format:Y-m-d'],
            'window_key' => ['required', 'string', Rule::in(array_column(Settings::bookings()['windows'], 'key'))],
            'name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email', 'max:150'],
            'phone' => ['required', 'string', 'max:30'],
            'line1' => ['required', 'string', 'max:150'],
            'line2' => ['nullable', 'string', 'max:150'],
            'postcode' => ['required', 'regex:/^\d{4}$/'],
            'access_instructions' => ['nullable', 'string', 'max:500'],
            'parking' => ['nullable', 'string', 'max:200'],
            'pets' => ['nullable', 'string', 'max:200'],
            'customer_notes' => ['nullable', 'string', 'max:2000'],
            'accept_terms' => ['accepted'],
            // Honeypot: real visitors never see or fill this field.
            'website' => ['prohibited'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'service_id.exists' => 'That service can’t be booked online. Request a quote instead.',
            'window_key.in' => 'Choose an arrival time.',
            'minutes.multiple_of' => 'Choose the hours in half-hour steps.',
            'minutes.max' => 'For more than '.(PriceEstimator::MAX_MINUTES / 60).' hours, request a quote and we’ll plan it with you.',
            'postcode.regex' => 'Enter your four-digit postcode.',
            'phone.required' => 'Add a phone number so the team can reach you on the day.',
            'accept_terms.accepted' => 'Please accept the booking terms.',
        ];
    }

    /** The suburb Maidora cleans that matches what was typed (by name, ignoring case and spacing). */
    public static function area(string $suburb): ?ServiceArea
    {
        $name = mb_strtolower(preg_replace('/\s+/', ' ', trim($suburb)) ?? '');

        return $name === '' ? null : ServiceArea::query()->where('is_serviced', true)->whereRaw('lower(suburb) = ?', [$name])->first();
    }
}
