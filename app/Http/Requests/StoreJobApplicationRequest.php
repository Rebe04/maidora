<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\SingleLineInput;
use App\Models\JobApplication;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreJobApplicationRequest extends FormRequest
{
    use SingleLineInput;

    protected function prepareForValidation(): void
    {
        $this->singleLine(['name', 'email', 'phone', 'suburb']);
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
            'name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email', 'max:150'],
            'phone' => ['required', 'string', 'max:30'],
            'suburb' => ['required', 'string', 'max:80'],
            // {mon: ['am', 'pm'], …}: only known days and slots, and at least one slot overall.
            'availability' => [
                'required',
                'array:'.implode(',', array_keys(JobApplication::DAYS)),
                function (string $attribute, mixed $value, Closure $fail) {
                    if (JobApplication::normaliseAvailability(array_map(fn ($slots) => (array) $slots, (array) $value)) === []) {
                        $fail('Choose at least one time you can work.');
                    }
                },
            ],
            'availability.*' => ['array'],
            // No `distinct`: it would compare slots across days. Repeats are dropped by `normaliseAvailability()`.
            'availability.*.*' => ['string', Rule::in(array_keys(JobApplication::SLOTS))],
            'experience' => ['nullable', 'string', 'max:2000'],
            'right_to_work' => ['required', 'boolean'],
            'has_licence' => ['required', 'boolean'],
            'has_car' => ['required', 'boolean'],
            'police_check' => ['required', Rule::in(array_keys(JobApplication::POLICE_CHECK))],
            // Optional: plenty of great cleaners don't have a CV.
            'cv' => ['nullable', 'file', 'mimes:pdf,doc,docx', 'max:5120'],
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
            'availability.required' => 'Choose at least one time you can work.',
            'availability.array' => 'Choose times from the grid.',
            'availability.*.*.in' => 'Choose times from the grid.',
            'phone.required' => 'Tell us your mobile number.',
            'suburb.required' => 'Tell us the suburb you live in.',
            'right_to_work.required' => 'Let us know whether you have the right to work in Australia.',
            'has_licence.required' => 'Let us know whether you have a driver’s licence.',
            'has_car.required' => 'Let us know whether you have a car.',
            'police_check.required' => 'Let us know about your police check.',
            'cv.mimes' => 'Upload your CV as a PDF or Word document.',
            'cv.max' => 'Your CV must be 5 MB or smaller.',
        ];
    }
}
