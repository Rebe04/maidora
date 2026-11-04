<?php

namespace App\Http\Requests\Admin;

use App\Enums\Region;
use App\Models\ServiceArea;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ServiceAreaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'suburb' => trim((string) $this->input('suburb')),
            'postcode' => trim((string) $this->input('postcode')),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'suburb' => [
                'required', 'string', 'max:60',
                // Case-insensitive, so "norwood" can't sit next to "Norwood" (SQLite compares case-sensitively).
                function (string $attribute, mixed $value, Closure $fail) {
                    $taken = ServiceArea::query()
                        ->whereRaw('lower(suburb) = ?', [mb_strtolower((string) $value)])
                        ->where('postcode', $this->input('postcode'))
                        ->when($this->route('area'), fn ($query, ServiceArea $area) => $query->whereKeyNot($area->getKey()))
                        ->exists();

                    if ($taken) {
                        $fail('This suburb is already on the list.');
                    }
                },
            ],
            'postcode' => ['required', 'regex:/^5\d{3}$/'],
            'region' => ['required', Rule::enum(Region::class)],
            'is_serviced' => ['required', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'postcode.regex' => 'Use a 4-digit South Australian postcode (5xxx).',
        ];
    }
}
