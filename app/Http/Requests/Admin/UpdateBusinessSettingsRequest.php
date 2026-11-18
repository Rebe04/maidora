<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

class UpdateBusinessSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->can('manage-settings');
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:100'],
            'email' => ['nullable', 'email', 'max:150'],
            'phone' => ['nullable', 'string', 'max:30'],
            'abn' => ['nullable', 'string', 'regex:/^[0-9 ]{11,14}$/'],
            'locality' => ['required', 'string', 'max:100'],
            'street_address' => ['nullable', 'string', 'max:120'],
            'suburb' => ['nullable', 'string', 'max:60'],
            'postcode' => ['nullable', 'regex:/^[0-9]{4}$/'],
            'facebook' => ['nullable', 'url', 'max:255'],
            'instagram' => ['nullable', 'url', 'max:255'],
            'notification_email' => ['nullable', 'email', 'max:150'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'abn.regex' => 'Enter the 11-digit ABN, e.g. 12 345 678 901.',
            'postcode.regex' => 'Enter the 4-digit postcode, e.g. 5012.',
        ];
    }
}
