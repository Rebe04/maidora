<?php

namespace App\Http\Requests;

use App\Content\ContactPage;
use App\Content\PageRepository;
use App\Http\Requests\Concerns\SingleLineInput;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreContactMessageRequest extends FormRequest
{
    use SingleLineInput;

    protected function prepareForValidation(): void
    {
        $this->singleLine(['name', 'email', 'phone']);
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
            'phone' => ['nullable', 'string', 'max:30'],
            // The topics the Contact page currently offers (editable in Pages).
            'topic' => ['required', 'string', Rule::in(app(PageRepository::class)->content(ContactPage::KEY)['form']['topics'])],
            'message' => ['required', 'string', 'max:3000'],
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
            'topic.required' => 'Choose what your message is about.',
            'topic.in' => 'Choose one of the listed topics.',
            'message.required' => 'Write your message.',
        ];
    }
}
