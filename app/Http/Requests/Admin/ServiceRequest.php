<?php

namespace App\Http\Requests\Admin;

use App\Content\ReservedSlugs;
use App\Enums\ServiceIcon;
use App\Rules\AssetHasAltText;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ServiceRequest extends FormRequest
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
            'slug' => [
                'required', 'string', 'max:80', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/',
                Rule::unique('services', 'slug')->ignore($this->route('service')),
                Rule::notIn(ReservedSlugs::ALL),
            ],
            'title' => ['required', 'string', 'max:80'],
            'short_title' => ['required', 'string', 'max:40'],
            'heading' => ['required', 'string', 'max:120'],
            'tag' => ['required', 'string', 'max:60'],
            'summary' => ['required', 'string', 'max:600'],
            'cta' => ['required', 'string', 'max:60'],
            'icon' => ['required', Rule::enum(ServiceIcon::class)],
            'asks_frequency' => ['required', 'boolean'],
            // Dollars in the form, cents in the database (see serviceData()); minutes for time.
            // No rate means "no price"; $0 would show "From $0". Online booking needs a rate.
            'hourly_rate' => ['nullable', 'numeric', 'decimal:0,2', 'min:1', 'max:1000', 'required_if_accepted:is_bookable'],
            'min_minutes' => ['nullable', 'integer', 'min:30', 'max:480', 'multiple_of:30', 'required_with:hourly_rate'],
            // The price for the minimum hours; empty is minimum × rate.
            'price_from' => ['nullable', 'numeric', 'decimal:0,2', 'min:1', 'max:10000'],
            'booking_fee' => ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:1000'],
            'highlights' => ['required', 'array', 'min:1', 'max:6'],
            'highlights.*' => ['required', 'string', 'max:120'],
            // The cleaner's list on "My jobs"; empty shows none.
            'checklist' => ['present', 'array', 'max:20'],
            'checklist.*' => ['required', 'string', 'max:120'],
            'image_asset_id' => ['nullable', 'integer', 'exists:assets,id', new AssetHasAltText],
            'before_image_id' => ['nullable', 'integer', 'exists:assets,id', new AssetHasAltText],
            'after_image_id' => ['nullable', 'integer', 'exists:assets,id', 'different:before_image_id', new AssetHasAltText],
            'faq_ids' => ['present', 'array', 'max:8'],
            'faq_ids.*' => ['integer', 'distinct', 'exists:faqs,id'],
            'seo_title' => ['nullable', 'string', 'max:70'],
            'meta_description' => ['nullable', 'string', 'max:170'],
            'is_published' => ['required', 'boolean'],
            // Online booking. The usual time for one cleaner only suggests how many hours to book.
            'is_bookable' => ['sometimes', 'boolean'],
            'duration_base' => ['nullable', 'integer', 'min:15', 'max:720'],
            'duration_per_bedroom' => ['nullable', 'integer', 'min:0', 'max:240'],
            'duration_per_bathroom' => ['nullable', 'integer', 'min:0', 'max:240'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'slug.not_in' => 'This address is reserved for another page.',
            'slug.regex' => 'Use lowercase letters, numbers and dashes only.',
            'slug.unique' => 'Another service already uses this address.',
            'highlights.*.required' => 'Fill in or remove empty lines.',
            'checklist.*.required' => 'Fill in or remove empty lines.',
            'hourly_rate.decimal' => 'Use dollars and cents, e.g. 40 or 42.50.',
            'hourly_rate.min' => 'Leave it empty to show no price for this service.',
            'hourly_rate.required_if_accepted' => 'Online bookings are priced by the hour: enter the hourly rate.',
            'min_minutes.required_with' => 'Choose the fewest hours a booking can have.',
            'min_minutes.multiple_of' => 'Use whole or half hours.',
            'price_from.decimal' => 'Use dollars and cents, e.g. 260 or 260.50.',
            'price_from.min' => 'Leave it empty to charge the minimum hours at the hourly rate.',
            'booking_fee.decimal' => 'Use dollars and cents, e.g. 25 or 25.50.',
        ];
    }

    /**
     * The validated service fields, money converted to cents.
     *
     * @return array<string, mixed>
     */
    public function serviceData(): array
    {
        $data = $this->safe()->except('faq_ids');

        foreach (['hourly_rate', 'price_from'] as $field) {
            if (array_key_exists($field, $data)) {
                $data[$field] = $data[$field] === null ? null : (int) round((float) $data[$field] * 100);
            }
        }
        if (array_key_exists('booking_fee', $data)) {
            // Empty means no fee.
            $data['booking_fee'] = (int) round((float) ($data['booking_fee'] ?? 0) * 100);
        }

        return $data;
    }
}
