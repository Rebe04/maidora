<?php

namespace App\Http\Requests;

use App\Content\ServiceRepository;
use App\Http\Requests\Concerns\SingleLineInput;
use App\Models\QuoteRequest;
use App\Support\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreQuoteRequest extends FormRequest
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
        $form = Settings::forms()['quote'];

        return [
            'service' => ['required', 'string', Rule::in([QuoteRequest::UNSURE, ...app(ServiceRepository::class)->slugs()])],
            'suburb' => ['required', 'string', 'max:80'],
            'bedrooms' => ['nullable', Rule::in(['1', '2', '3', '4', '5+'])],
            'bathrooms' => ['nullable', Rule::in(['1', '2', '3', '4+'])],
            'frequency' => ['nullable', Rule::in(['weekly', 'fortnightly', 'once'])],
            // Fields the owner switched off are dropped, whatever is sent.
            'preferred_date' => $form['ask_date'] ? ['nullable', 'date', 'after_or_equal:'.$this->earliestDate()->toDateString()] : ['exclude'],
            'priorities' => $form['ask_priorities'] ? ['nullable', 'string', 'max:2000'] : ['exclude'],
            'name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email', 'max:150'],
            'phone' => [$form['phone_required'] ? 'required' : 'nullable', 'string', 'max:30'],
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
            'service.required' => 'Choose the service you are interested in.',
            'suburb.required' => 'Tell us your suburb so we can confirm availability.',
            'preferred_date.after_or_equal' => Settings::forms()['quote']['lead_days'] === 0
                ? 'Choose a date from today onwards.'
                : 'Choose a date from '.$this->earliestDate()->format('l j F').' onwards.',
            'phone.required' => 'Add a phone number so we can call you about your quote.',
        ];
    }

    private function earliestDate(): CarbonImmutable
    {
        return Settings::earliestQuoteDate();
    }
}
