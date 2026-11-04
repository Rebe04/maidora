<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

/** An extra (inside the oven, windows…), charged by its time at the service's hourly rate. */
class PriceExtraRequest extends FormRequest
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
            'name' => ['required', 'string', 'max:80'],
            'description' => ['nullable', 'string', 'max:200'],
            'unit' => ['nullable', 'string', 'max:40'],
            'is_published' => ['required', 'boolean'],
            // Added to the booked time; quarter hours, like planned times.
            'duration_minutes' => ['nullable', 'integer', 'min:0', 'max:240', 'multiple_of:15'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'duration_minutes.multiple_of' => 'Use steps of 15 minutes, e.g. 15, 30 or 45.',
        ];
    }

    /** @return array<string, mixed> */
    public function extraData(): array
    {
        $data = $this->validated();
        // An empty field means no extra time.
        $data['duration_minutes'] = (int) ($data['duration_minutes'] ?? 0);

        return $data;
    }
}
