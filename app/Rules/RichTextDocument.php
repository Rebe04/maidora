<?php

namespace App\Rules;

use App\Models\Asset;
use App\Support\RichText;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * A rich-text field: an editor document (`{type: 'doc', content: […]}`) whose
 * text stays under `$max` characters, and that has some text when `$required`
 * (publishing). Unknown nodes are not an error; `RichText::sanitize()` drops them.
 */
class RichTextDocument implements ValidationRule
{
    public function __construct(private readonly int $max, private readonly bool $required = false) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ($value === null && ! $this->required) {
            return;
        }

        if (! is_array($value) || ($value['type'] ?? null) !== 'doc') {
            $fail('The :attribute must be formatted text.');

            return;
        }

        $document = RichText::sanitize($value);
        $length = mb_strlen(RichText::plainText($document));

        if ($this->required && $length === 0) {
            $fail('The :attribute field is required.');
        } elseif ($length > $this->max) {
            $fail("The :attribute must not be longer than {$this->max} characters.");
        }

        // Publishing: every photo in the text must still be in the library, with alt text for screen readers.
        $ids = RichText::assetIds($document);
        if ($this->required && $ids !== []) {
            $ready = Asset::query()->whereKey($ids)->whereNotNull('alt')->where('alt', '!=', '')->pluck('id')->all();
            if (array_diff($ids, $ready) !== []) {
                $fail('Every image in the :attribute needs alt text (add it in Media), or remove the image.');
            }
        }
    }
}
