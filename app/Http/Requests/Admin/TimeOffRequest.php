<?php

namespace App\Http\Requests\Admin;

use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Validator;

/** Time off for one team, or the whole business when no team is given: whole days, or a part of one. */
class TimeOffRequest extends FormRequest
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
            'crew_id' => ['nullable', 'integer', 'exists:crews,id'],
            'all_day' => ['required', 'boolean'],
            'start_date' => ['required', 'date_format:Y-m-d'],
            'end_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:start_date'],
            'start_time' => ['exclude_if:all_day,true', 'required', 'date_format:H:i'],
            'end_time' => ['exclude_if:all_day,true', 'required', 'date_format:H:i'],
            'reason' => ['nullable', 'string', 'max:120'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'end_date.after_or_equal' => 'The last day can’t be before the first.',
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
                if (! $this->endsAt()->gt($this->startsAt())) {
                    $validator->errors()->add('end_time', 'The time off must end after it starts.');
                } elseif (! $this->endsAt()->isFuture()) {
                    // It would be saved but never shown or used: say so instead.
                    $validator->errors()->add($this->boolean('all_day') ? 'end_date' : 'end_time', 'That time has already passed.');
                }
            },
        ];
    }

    public function startsAt(): CarbonImmutable
    {
        return CarbonImmutable::parse($this->input('start_date').' '.($this->boolean('all_day') ? '00:00' : $this->input('start_time')));
    }

    /** Whole days end at midnight after the last day. */
    public function endsAt(): CarbonImmutable
    {
        return $this->boolean('all_day')
            ? CarbonImmutable::parse($this->input('end_date'))->addDay()
            : CarbonImmutable::parse($this->input('end_date').' '.$this->input('end_time'));
    }
}
