<?php

namespace App\Models;

use Database\Factories\AddressFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Where a customer wants a clean. Access instructions (key safe codes,
 * alarm) are encrypted at rest and only shown to the team.
 */
class Address extends Model
{
    /** @use HasFactory<AddressFactory> */
    use HasFactory;

    /** The fields that identify the place (instructions and notes don't). */
    public const PLACE_FIELDS = ['line1', 'line2', 'suburb', 'postcode'];

    protected $fillable = ['line1', 'line2', 'suburb', 'postcode', 'state', 'access_instructions', 'parking', 'pets'];

    /** Never serialised by accident (props, CSV, emails): read the attribute explicitly where the team needs it. */
    protected $hidden = ['access_instructions'];

    protected function casts(): array
    {
        return [
            'access_instructions' => 'encrypted',
        ];
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /** "12 Rose St, Unit 3, Norwood SA 5067" */
    public function oneLine(): string
    {
        $place = trim(implode(' ', array_filter([$this->suburb, $this->state, $this->postcode])));

        return implode(', ', array_filter([$this->line1, $this->line2, $place]));
    }

    /**
     * Whether these fields describe this same place, ignoring case, spacing and punctuation.
     *
     * @param  array<string, mixed>  $fields
     */
    public function isSamePlace(array $fields): bool
    {
        foreach (self::PLACE_FIELDS as $field) {
            if (self::normalize($this->{$field}) !== self::normalize($fields[$field] ?? null)) {
                return false;
            }
        }

        return true;
    }

    private static function normalize(mixed $value): string
    {
        return trim((string) preg_replace('/[\s,.]+/u', ' ', mb_strtolower((string) $value)));
    }
}
