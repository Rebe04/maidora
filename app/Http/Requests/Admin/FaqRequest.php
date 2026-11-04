<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

class FaqRequest extends FormRequest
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
            'question' => ['required', 'string', 'max:200'],
            'answer' => ['required', 'string', 'max:1500'],
            'is_published' => ['required', 'boolean'],
            'show_on_home' => ['required', 'boolean'],
            'show_on_prices' => ['sometimes', 'boolean'],
        ];
    }
}
