<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

/** Moving a booking: to an arrival window (a free team is found) or to an exact time and team. */
class MoveBookingRequest extends FormRequest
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
            ...AdminBookingRequest::timeRules(),
            'notify' => ['boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return (new AdminBookingRequest)->messages();
    }
}
