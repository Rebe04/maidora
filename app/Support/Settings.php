<?php

namespace App\Support;

use App\Models\Setting;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;

/**
 * Cached access to the key/value settings managed from the admin.
 * Keys are namespaced with dots, e.g. `business.phone`.
 */
class Settings
{
    private const CACHE_KEY = 'settings';

    /**
     * @return array<string, mixed>
     */
    public static function all(): array
    {
        return Cache::rememberForever(self::CACHE_KEY, fn () => Setting::query()->pluck('value', 'key')->all());
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        $all = self::all();

        return array_key_exists($key, $all) ? $all[$key] : $default;
    }

    /**
     * @param  array<string, mixed>  $values
     */
    public static function set(array $values): void
    {
        foreach ($values as $key => $value) {
            Setting::updateOrCreate(['key' => $key], ['value' => $value]);
        }

        Cache::forget(self::CACHE_KEY);
    }

    /**
     * Business identity and contact details, with config values as defaults
     * until the owner saves them from the admin.
     *
     * @return array{name: string, email: ?string, phone: ?string, abn: ?string, locality: string, street_address: ?string, suburb: ?string, postcode: ?string, facebook: ?string, instagram: ?string, notification_email: ?string}
     */
    public static function business(): array
    {
        $defaults = [
            'name' => 'Maidora Cleaning Services',
            'email' => config('maidora.email'),
            'phone' => config('maidora.phone'),
            'abn' => null,
            'locality' => 'Adelaide, South Australia',
            // The office address the owner gave (2026-11-17); editable in Business details.
            'street_address' => '8/197 Hanson Rd',
            'suburb' => 'Athol Park',
            'postcode' => '5012',
            'facebook' => null,
            'instagram' => null,
            'notification_email' => config('maidora.quote_recipient'),
        ];

        foreach ($defaults as $key => $default) {
            $defaults[$key] = self::get("business.{$key}", $default);
        }

        return $defaults;
    }

    /**
     * Price display settings. Prices stay hidden until the owner switches them
     * on (with real figures), and recurring discounts start at 0 %.
     *
     * @return array{public: bool, weekly_discount: int, fortnightly_discount: int}
     */
    public static function prices(): array
    {
        return [
            'public' => (bool) self::get('prices.public', false),
            'weekly_discount' => (int) self::get('prices.weekly_discount', 0),
            'fortnightly_discount' => (int) self::get('prices.fortnightly_discount', 0),
        ];
    }

    /** The website's forms, as `forms.{form}.*` settings are keyed. */
    public const FORMS = ['quote', 'message', 'application'];

    /** How long applications may be kept, in months (the owner picks one). */
    public const RETENTION_OPTIONS = [6, 12, 24];

    /**
     * How the website's forms behave, with the launch behaviour as defaults.
     *
     * @return array{
     *     quote: array{recipients: list<string>, confirmation: bool, ask_date: bool, ask_priorities: bool, phone_required: bool, lead_days: int},
     *     message: array{recipients: list<string>, confirmation: bool},
     *     application: array{recipients: list<string>, confirmation: bool, retention_months: int},
     * }
     */
    public static function forms(): array
    {
        $common = fn (string $form) => [
            'recipients' => array_values(array_filter((array) self::get("forms.{$form}.recipients", []), 'is_string')),
            'confirmation' => (bool) self::get("forms.{$form}.confirmation", true),
        ];
        $retention = (int) self::get('forms.application.retention_months', 12);

        return [
            'quote' => [
                ...$common('quote'),
                'ask_date' => (bool) self::get('forms.quote.ask_date', true),
                'ask_priorities' => (bool) self::get('forms.quote.ask_priorities', true),
                'phone_required' => (bool) self::get('forms.quote.phone_required', false),
                'lead_days' => max(0, min(14, (int) self::get('forms.quote.lead_days', 0))),
            ],
            'message' => $common('message'),
            'application' => [
                ...$common('application'),
                'retention_months' => in_array($retention, self::RETENTION_OPTIONS, true) ? $retention : 12,
            ],
        ];
    }

    /**
     * Who is emailed when a form is sent: the form's own list, or the business's
     * notification address while that list is empty.
     *
     * @return list<string>
     */
    public static function recipients(string $form): array
    {
        $recipients = self::forms()[$form]['recipients'] ?? [];

        return $recipients !== [] ? $recipients : array_values(array_filter([self::business()['notification_email']]));
    }

    /**
     * The quote form's options the website needs to draw the form.
     *
     * @return array{askDate: bool, askPriorities: bool, phoneRequired: bool, leadDays: int, minDate: string}
     */
    public static function quoteForm(): array
    {
        $quote = self::forms()['quote'];

        return [
            'askDate' => $quote['ask_date'],
            'askPriorities' => $quote['ask_priorities'],
            'phoneRequired' => $quote['phone_required'],
            'leadDays' => $quote['lead_days'],
            'minDate' => self::earliestQuoteDate()->toDateString(),
        ];
    }

    /** The first date a clean can be requested for: the business's today plus the notice period. */
    public static function earliestQuoteDate(): CarbonImmutable
    {
        return CarbonImmutable::today()->addDays(self::forms()['quote']['lead_days']);
    }

    /** The arrival windows offered until the owner sets their own (the client's three, 2026-12-21). */
    public const DEFAULT_BOOKING_WINDOWS = [
        ['key' => 'morning', 'label' => '8–11 am', 'start' => '08:00', 'end' => '11:00'],
        ['key' => 'midday', 'label' => '11 am–2 pm', 'start' => '11:00', 'end' => '14:00'],
        ['key' => 'afternoon', 'label' => '2–5 pm', 'start' => '14:00', 'end' => '17:00'],
    ];

    /** The weekdays customers can choose until the owner sets their own: Monday to Saturday. */
    public const DEFAULT_BOOKING_DAYS = [1, 2, 3, 4, 5, 6];

    /** The booking terms until the owner saves their own (the client's cancellation policy, Fase 7H). */
    public const DEFAULT_BOOKING_TERMS = 'Cancellations and rescheduling: Please give Maidora at least 24 hours’ notice to cancel or reschedule a booking. Cancellations made with less than 24 hours’ notice may incur a fee of $50 to cover costs already committed for the booking. If our cleaner has already travelled to the property and cannot access it, a call-out fee of $50 may apply. We’ll tell you about any applicable fee before confirming your booking.';

    /**
     * How online booking works, with safe defaults: off until the owner has set
     * up crews and hours, and every request confirmed by hand.
     *
     * @return array{
     *     enabled: bool,
     *     windows: list<array{key: string, label: string, start: string, end: string}>, days: list<int>,
     *     lead_hours: int, horizon_days: int, buffer_minutes: int, cancel_cutoff_hours: int,
     *     reminder_hours: int, series_weeks_ahead: int, recipients: list<string>, terms: string, review_url: ?string,
     * }
     */
    public static function bookings(): array
    {
        $int = fn (string $key, int $default, int $min, int $max) => max($min, min($max, (int) self::get("bookings.{$key}", $default)));
        $text = fn (string $key) => is_string($value = self::get("bookings.{$key}")) && trim($value) !== '' ? trim($value) : null;

        return [
            'enabled' => (bool) self::get('bookings.enabled', false),
            'windows' => self::bookingWindows(self::get('bookings.windows')),
            'days' => self::bookingDays(self::get('bookings.days')),
            'lead_hours' => $int('lead_hours', 24, 0, 168),
            'horizon_days' => $int('horizon_days', 30, 7, 180),
            'buffer_minutes' => $int('buffer_minutes', 30, 0, 120),
            'cancel_cutoff_hours' => $int('cancel_cutoff_hours', 24, 0, 168),
            'reminder_hours' => $int('reminder_hours', 48, 0, 168),
            'series_weeks_ahead' => $int('series_weeks_ahead', 8, 2, 26),
            'recipients' => array_values(array_filter((array) self::get('bookings.recipients', []), 'is_string')),
            // Emptied in the admin, it goes back to the default.
            'terms' => $text('terms') ?? self::DEFAULT_BOOKING_TERMS,
            'review_url' => $text('review_url'),
        ];
    }

    /**
     * Who is emailed about bookings: the booking list, or the business's notification address while it's empty.
     *
     * @return list<string>
     */
    public static function bookingRecipients(): array
    {
        $recipients = self::bookings()['recipients'];

        return $recipients !== [] ? $recipients : array_values(array_filter([self::business()['notification_email']]));
    }

    /**
     * The weekdays customers can choose on the website (ISO, 1 = Monday), in order;
     * Monday to Saturday while none are saved or what's saved isn't a list of weekdays.
     *
     * @return list<int>
     */
    private static function bookingDays(mixed $saved): array
    {
        $days = is_array($saved) ? array_values(array_unique(array_filter($saved, fn ($day) => is_int($day) && $day >= 1 && $day <= 7))) : [];
        sort($days);

        return $days === [] ? self::DEFAULT_BOOKING_DAYS : $days;
    }

    /**
     * The saved arrival windows, or the defaults when none are saved or any is malformed.
     *
     * @return list<array{key: string, label: string, start: string, end: string}>
     */
    private static function bookingWindows(mixed $saved): array
    {
        if (! is_array($saved) || $saved === []) {
            return self::DEFAULT_BOOKING_WINDOWS;
        }

        $windows = [];
        foreach ($saved as $window) {
            $valid = is_array($window)
                && is_string($window['key'] ?? null) && preg_match('/^[a-z0-9-]{1,30}$/', $window['key'])
                && is_string($window['label'] ?? null) && trim($window['label']) !== '' && mb_strlen(trim($window['label'])) <= 40
                && is_string($window['start'] ?? null) && preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $window['start'])
                && is_string($window['end'] ?? null) && preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $window['end'])
                && $window['start'] < $window['end'];
            if (! $valid) {
                return self::DEFAULT_BOOKING_WINDOWS;
            }
            $windows[] = ['key' => $window['key'], 'label' => trim($window['label']), 'start' => $window['start'], 'end' => $window['end']];
        }

        // Keys identify windows on bookings: a repeated one would make two windows indistinguishable.
        if (count(array_unique(array_column($windows, 'key'))) !== count($windows)) {
            return self::DEFAULT_BOOKING_WINDOWS;
        }

        return $windows;
    }

    /**
     * Public contact details, with empty values removed.
     *
     * @return array{email?: string, phone?: string, address?: string}
     */
    public static function publicContact(): array
    {
        $business = self::business();

        return array_filter([
            'email' => $business['email'],
            'phone' => $business['phone'],
            'address' => self::address($business),
        ]);
    }

    /**
     * The office address on one line ("8/197 Hanson Rd, Athol Park SA 5012"), or null without a street.
     *
     * @param  array<string, mixed>  $business  `business()`.
     */
    public static function address(array $business): ?string
    {
        if (! filled($business['street_address'] ?? null)) {
            return null;
        }

        $place = trim(implode(' ', array_filter([$business['suburb'] ?? null, 'SA', $business['postcode'] ?? null])));

        return trim($business['street_address']).', '.$place;
    }
}
