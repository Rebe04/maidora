<?php

namespace App\Rules;

use App\Models\Asset;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/** Images placed on the website must describe themselves (WCAG, SEO). */
class AssetHasAltText implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ($value !== null && blank(Asset::query()->whereKey($value)->value('alt'))) {
            $fail('Add alt text to this image in the Media library before using it.');
        }
    }
}
