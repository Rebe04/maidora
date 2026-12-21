<?php

namespace App\Http\Requests\Admin;

use App\Http\Controllers\Admin\BookingSettingsController;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Validator;

class UpdateBookingSettingsRequest extends FormRequest
{
    public const MAX_RECIPIENTS = 5;

    public const MAX_WINDOWS = 6;

    public function authorize(): bool
    {
        return Gate::allows('manage-settings');
    }

    /** Recipients arrive as one comma (or line) separated string, like the form settings. */
    protected function prepareForValidation(): void
    {
        // An empty box arrives as null (ConvertEmptyStringsToNull): no addresses.
        $raw = $this->input('recipients') ?? '';
        if (is_string($raw)) {
            $this->merge(['recipients' => array_values(array_filter(array_map('trim', preg_split('/[\s,;]+/', $raw) ?: [])))]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'enabled' => ['required', 'boolean'],
            // The weekdays customers can choose (ISO, 1 = Monday).
            'days' => ['required', 'array', 'min:1', 'max:7'],
            'days.*' => ['integer', 'between:1,7', 'distinct'],
            'windows' => ['required', 'array', 'min:1', 'max:'.self::MAX_WINDOWS],
            'windows.*' => ['array:key,label,start,end'],
            // Existing windows keep their key (bookings and regular cleans refer to it); new ones get one.
            'windows.*.key' => ['nullable', 'string', 'regex:/^[a-z0-9-]{1,30}$/', 'distinct'],
            'windows.*.label' => ['required', 'string', 'max:40'],
            // On the quarter hour: start times are planned on a 15-minute grid.
            'windows.*.start' => ['required', 'string', 'regex:/^([01]\d|2[0-3]):(00|15|30|45)$/'],
            'windows.*.end' => ['required', 'string', 'regex:/^([01]\d|2[0-3]):(00|15|30|45)$/'],
            'lead_hours' => ['required', 'integer', 'min:0', 'max:168'],
            'horizon_days' => ['required', 'integer', 'min:7', 'max:180'],
            'buffer_minutes' => ['required', 'integer', 'min:0', 'max:120'],
            'cancel_cutoff_hours' => ['required', 'integer', 'min:0', 'max:168'],
            'reminder_hours' => ['required', 'integer', 'min:0', 'max:168'],
            'series_weeks_ahead' => ['required', 'integer', 'min:2', 'max:26'],
            'recipients' => ['array', 'max:'.self::MAX_RECIPIENTS],
            'recipients.*' => ['string', 'email', 'max:150', 'distinct'],
            'terms' => ['nullable', 'string', 'max:2000'],
            'review_url' => ['nullable', 'url:http,https', 'max:300'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'days.required' => 'Choose at least one day customers can ask for.',
            'days.min' => 'Choose at least one day customers can ask for.',
            'windows.max' => 'Offer up to '.self::MAX_WINDOWS.' arrival windows.',
            'windows.min' => 'Offer at least one arrival window.',
            'windows.*.label.required' => 'Give every window a name, e.g. “8–11 am”.',
            'windows.*.start.regex' => 'Use a time on the quarter hour, like 08:00 or 08:30.',
            'windows.*.end.regex' => 'Use a time on the quarter hour, like 10:00 or 10:30.',
            'recipients.max' => 'Add up to '.self::MAX_RECIPIENTS.' addresses.',
            'recipients.*.email' => '“:input” isn’t a valid email address.',
            'recipients.*.distinct' => '“:input” is listed twice.',
            'review_url.url' => 'Paste the full link, starting with https://.',
        ];
    }

    /** @return array<int, callable(Validator): void> */
    public function after(): array
    {
        return [
            function (Validator $validator) {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                $windows = collect($this->input('windows'))->sortBy('start')->values();
                foreach ($windows as $index => $window) {
                    if ($window['start'] >= $window['end']) {
                        $validator->errors()->add('windows', "“{$window['label']}” must end after it starts.");

                        return;
                    }
                    $next = $windows[$index + 1] ?? null;
                    if ($next !== null && $window['end'] > $next['start']) {
                        $validator->errors()->add('windows', "“{$window['label']}” and “{$next['label']}” overlap. Arrival windows can’t overlap.");

                        return;
                    }
                }

                if ($this->boolean('enabled') && ! BookingSettingsController::setup()['ready']) {
                    $validator->errors()->add('enabled', 'Add at least one cleaner or team with working hours and one bookable service (with its durations) before switching online booking on.');
                }
            },
        ];
    }

    /**
     * The validated values as `bookings.*` settings, windows sorted by start time.
     *
     * @return array<string, mixed>
     */
    public function settings(): array
    {
        $data = $this->validated();
        $used = collect($data['windows'])->pluck('key')->filter()->all();

        $windows = collect($data['windows'])->sortBy('start')->values()->map(function (array $window) use (&$used) {
            $key = $window['key'] ?? null;
            if ($key === null || $key === '') {
                $base = Str::limit(Str::slug($window['label']), 24, '') ?: 'window';
                $key = $base;
                for ($n = 2; in_array($key, $used, true); $n++) {
                    $key = "{$base}-{$n}";
                }
                $used[] = $key;
            }

            return ['key' => $key, 'label' => trim($window['label']), 'start' => $window['start'], 'end' => $window['end']];
        })->all();

        return [
            'bookings.enabled' => (bool) $data['enabled'],
            'bookings.days' => collect($data['days'])->map(fn ($day) => (int) $day)->sort()->values()->all(),
            'bookings.windows' => $windows,
            'bookings.lead_hours' => (int) $data['lead_hours'],
            'bookings.horizon_days' => (int) $data['horizon_days'],
            'bookings.buffer_minutes' => (int) $data['buffer_minutes'],
            'bookings.cancel_cutoff_hours' => (int) $data['cancel_cutoff_hours'],
            'bookings.reminder_hours' => (int) $data['reminder_hours'],
            'bookings.series_weeks_ahead' => (int) $data['series_weeks_ahead'],
            'bookings.recipients' => array_values($data['recipients'] ?? []),
            'bookings.terms' => $data['terms'] ?? null,
            'bookings.review_url' => $data['review_url'] ?? null,
        ];
    }
}
