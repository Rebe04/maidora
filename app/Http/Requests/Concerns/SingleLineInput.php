<?php

namespace App\Http\Requests\Concerns;

/**
 * Public forms: single-line fields (name, phone…) end up in plain-text emails
 * and subjects, so line breaks and other control characters become spaces.
 */
trait SingleLineInput
{
    /** @param  list<string>  $keys */
    protected function singleLine(array $keys): void
    {
        $clean = [];

        foreach ($keys as $key) {
            if (is_string($value = $this->input($key))) {
                $clean[$key] = trim((string) preg_replace('/[\x00-\x1F\x7F]+/', ' ', $value));
            }
        }

        $this->merge($clean);
    }
}
