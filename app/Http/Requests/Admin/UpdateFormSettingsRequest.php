<?php

namespace App\Http\Requests\Admin;

use App\Support\Settings;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class UpdateFormSettingsRequest extends FormRequest
{
    /** Notification addresses per form. */
    public const MAX_RECIPIENTS = 5;

    public function authorize(): bool
    {
        return Gate::allows('manage-settings');
    }

    /** Recipients arrive as one comma (or line) separated string per form. */
    protected function prepareForValidation(): void
    {
        $data = $this->all();

        foreach (Settings::FORMS as $form) {
            if (! is_array($data[$form] ?? null)) {
                continue; // not a group of fields: the rules below reject it
            }
            $raw = $data[$form]['recipients'] ?? '';
            if (is_string($raw)) {
                $data[$form]['recipients'] = array_values(array_filter(array_map('trim', preg_split('/[\s,;]+/', $raw) ?: [])));
            }
        }

        $this->replace($data);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $rules = [];

        foreach (Settings::FORMS as $form) {
            $rules["{$form}.recipients"] = ['array', 'max:'.self::MAX_RECIPIENTS];
            $rules["{$form}.recipients.*"] = ['string', 'email', 'max:150', 'distinct'];
            $rules["{$form}.confirmation"] = ['required', 'boolean'];
        }

        return [
            ...$rules,
            'quote.ask_date' => ['required', 'boolean'],
            'quote.ask_priorities' => ['required', 'boolean'],
            'quote.phone_required' => ['required', 'boolean'],
            'quote.lead_days' => ['required', 'integer', 'min:0', 'max:14'],
            'application.retention_months' => ['required', 'integer', Rule::in(Settings::RETENTION_OPTIONS)],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        $messages = [];

        foreach (Settings::FORMS as $form) {
            $messages["{$form}.recipients.max"] = 'Add up to '.self::MAX_RECIPIENTS.' addresses.';
            $messages["{$form}.recipients.*.email"] = '“:input” isn’t a valid email address.';
            $messages["{$form}.recipients.*.distinct"] = '“:input” is listed twice.';
        }

        return $messages;
    }

    /**
     * The validated values as `forms.*` settings.
     *
     * @return array<string, mixed>
     */
    public function settings(): array
    {
        $settings = [];

        foreach ($this->validated() as $form => $values) {
            foreach ($values as $key => $value) {
                $settings["forms.{$form}.{$key}"] = match (true) {
                    in_array($key, ['lead_days', 'retention_months'], true) => (int) $value,
                    $key === 'recipients' => array_values($value),
                    default => (bool) $value,
                };
            }
        }

        return $settings;
    }
}
