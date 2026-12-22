<?php

namespace App\Http\Requests;

use App\Bookings\BookingQuote;
use App\Bookings\Preferences;
use App\Content\PriceEstimator;
use App\Enums\BookingFrequency;
use App\Http\Requests\Concerns\SingleLineInput;
use App\Models\Service;
use App\Models\ServiceArea;
use App\Support\Settings;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/** A booking request made on the website (`/book`): the clean, the customer and when they would like it. */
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
            // Cleans a week, for a weekly clean (ignored otherwise).
            'visits_per_week' => ['nullable', 'integer', 'between:1,'.Preferences::MAX_VISITS_PER_WEEK],
            // The hours booked (extras aside); empty books the time suggested for the home.
            'minutes' => BookingQuote::minutesRules($this->input('service_id')),
            'extras' => ['array', 'max:20'],
            'extras.*' => ['integer', 'distinct', Rule::exists('price_extras', 'id')->where('is_published', true)],
            // The days that suit them: "any", or weekdays the business offers (ISO, 1 = Monday).
            'days' => ['required', 'array', 'min:1', 'max:8'],
            'days.*' => ['distinct', Rule::in([Preferences::ANY_DAY, ...Settings::bookings()['days']])],
            'window_key' => ['required', 'string', Rule::in(array_column(Settings::bookings()['windows'], 'key'))],
            // As soon as possible, or from a day of their choosing.
            'start' => ['required', Rule::in(['asap', 'date'])],
            'start_date' => [
                'exclude_unless:start,date', 'required', 'date_format:Y-m-d',
                'after_or_equal:'.Preferences::firstDay()->toDateString(), 'before_or_equal:'.Preferences::lastDay()->toDateString(),
            ],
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
    /** @return array<int, callable(Validator): void> */
    public function after(): array
    {
        return [
            function (Validator $validator) {
                if ($validator->errors()->hasAny(['service_id', 'frequency', 'visits_per_week', 'days', 'days.*'])) {
                    return;
                }
                // Two cleans a week need two days to happen on (or any day).
                $visits = Preferences::visitsFor($this->input('visits_per_week'), self::frequencyFor($this->integer('service_id'), (string) $this->input('frequency')));
                $days = (array) $this->input('days');
                if (! in_array(Preferences::ANY_DAY, $days, true) && count($days) < $visits) {
                    $validator->errors()->add('days', "Choose at least {$visits} days, or “Any day”.");
                }
            },
        ];
    }

    /** How often a clean of this service repeats: only services that ask how often do. */
    public static function frequencyFor(int $serviceId, string $frequency): BookingFrequency
    {
        return Service::query()->whereKey($serviceId)->value('asks_frequency')
            ? (BookingFrequency::tryFrom($frequency) ?? BookingFrequency::Once)
            : BookingFrequency::Once;
    }

    public function messages(): array
    {
        return [
            'service_id.exists' => 'That service can’t be booked online. Request a quote instead.',
            'window_key.in' => 'Choose an arrival time.',
            'window_key.required' => 'Choose an arrival time.',
            'days.required' => 'Choose the days that suit you, or “Any day”.',
            'visits_per_week.between' => 'Choose from 1 to '.Preferences::MAX_VISITS_PER_WEEK.' cleans a week.',
            'days.*.in' => 'Choose from the days shown.',
            'start.required' => 'Tell us when you’d like to start.',
            'start_date.required' => 'Choose the day you’d like to start.',
            'start_date.after_or_equal' => 'Choose a later day: we need a little notice.',
            'start_date.before_or_equal' => 'Choose an earlier day, or call us to book further ahead.',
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
