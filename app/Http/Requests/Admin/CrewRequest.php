<?php

namespace App\Http\Requests\Admin;

use App\Models\Crew;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * A team, or a cleaner who works alone, and their weekly hours: one entry per working day,
 * "HH:MM" times on the quarter hour. A cleaner's email (optional) is for their jobs app.
 */
class CrewRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows('manage-settings');
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:60'],
            'color' => ['required', Rule::in(Crew::COLORS)],
            ...($this->solo()
                ? ['email' => ['nullable', 'email', 'max:150'], 'phone' => ['nullable', 'string', 'max:40'], 'address' => ['nullable', 'string', 'max:200']]
                : ['members' => ['nullable', 'string', 'max:200']]),
            'is_active' => ['required', 'boolean'],
            'hours' => ['present', 'array', 'max:7'],
            'hours.*' => ['array:weekday,start,end'],
            'hours.*.weekday' => ['required', 'integer', 'between:1,7', 'distinct'],
            'hours.*.start' => ['required', 'string', 'regex:/^([01]\d|2[0-3]):(00|15|30|45)$/'],
            'hours.*.end' => ['required', 'string', 'regex:/^([01]\d|2[0-3]):(00|15|30|45)$/'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'hours.*.start.regex' => 'Use a time on the quarter hour, like 08:00 or 08:30.',
            'hours.*.end.regex' => 'Use a time on the quarter hour, like 16:00 or 16:30.',
            'hours.*.weekday.distinct' => 'Each day can only be listed once.',
        ];
    }

    /** @return array<int, callable(Validator): void> */
    public function after(): array
    {
        return [
            function (Validator $validator) {
                foreach ((array) $this->input('hours', []) as $index => $day) {
                    if (is_array($day) && is_string($day['start'] ?? null) && is_string($day['end'] ?? null) && $day['start'] >= $day['end']
                        && ! $validator->errors()->has("hours.{$index}.end")) {
                        $validator->errors()->add("hours.{$index}.end", 'The day must end after it starts.');
                    }
                }
            },
        ];
    }

    /** A cleaner who works alone (new, or the one being edited) rather than a team. */
    public function solo(): bool
    {
        $crew = $this->route('crew');

        return $crew instanceof Crew ? $crew->solo : $this->boolean('solo');
    }

    /** @return array{name: string, color: string, members?: ?string, phone?: ?string, address?: ?string, is_active: bool} */
    public function crewData(): array
    {
        return $this->safe()->only(['name', 'color', 'members', 'phone', 'address', 'is_active']);
    }

    /** The cleaner's email, for a solo cleaner given one. */
    public function email(): ?string
    {
        return $this->validated('email');
    }

    /** @return list<array{weekday: int, starts_at: string, ends_at: string}> */
    public function hours(): array
    {
        return collect($this->validated('hours'))
            ->map(fn (array $day) => ['weekday' => (int) $day['weekday'], 'starts_at' => "{$day['start']}:00", 'ends_at' => "{$day['end']}:00"])
            ->sortBy('weekday')
            ->values()
            ->all();
    }
}
