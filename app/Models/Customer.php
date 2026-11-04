<?php

namespace App\Models;

use App\Models\Concerns\HasNotes;
use Database\Factories\CustomerFactory;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

/** Someone who books cleans; one per email address. */
class Customer extends Model
{
    /** @use HasFactory<CustomerFactory> */
    use HasFactory, HasNotes;

    protected $fillable = ['name', 'email', 'phone', 'last_booked_at'];

    protected function casts(): array
    {
        return [
            'last_booked_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        // Through the models, so each booking's notes go too (the database cascade would skip them).
        // Bookings, then series, before the database removes the addresses (which they restrict).
        static::deleting(function (Customer $customer) {
            DB::transaction(function () use ($customer) {
                $customer->bookings()->each(fn (Booking $booking) => $booking->delete());
                $customer->series()->delete();
            });
        });
    }

    /** Emails are kept lowercase, so the same person is always the same customer. */
    protected function email(): Attribute
    {
        return Attribute::make(set: fn (string $value) => self::normalizeEmail($value));
    }

    public static function normalizeEmail(string $email): string
    {
        return mb_strtolower(trim($email));
    }

    public static function findByEmail(string $email): ?self
    {
        return self::query()->where('email', self::normalizeEmail($email))->first();
    }

    /** @return HasMany<Address, $this> */
    public function addresses(): HasMany
    {
        return $this->hasMany(Address::class);
    }

    /** @return HasMany<Booking, $this> */
    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class);
    }

    /** @return HasMany<BookingSeries, $this> */
    public function series(): HasMany
    {
        return $this->hasMany(BookingSeries::class);
    }
}
