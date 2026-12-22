<?php

namespace App\Bookings;

use App\Enums\BookingStatus;
use App\Events\Bookings\BookingStatusChanged;
use App\Models\Booking;
use Illuminate\Support\Facades\DB;
use LogicException;

/** Moves a booking to another status, stamping when and why, recording it and announcing it (emails listen). */
final class BookingTransitions
{
    /**
     * @param  'customer'|'team'|'system'  $by
     * @param  ?int  $priceFinal  Cents, saved with the change (e.g. when completing).
     *
     * @throws LogicException When the booking can't move to that status from its current one.
     */
    public static function apply(
        Booking $booking,
        BookingStatus $to,
        ?string $reason = null,
        string $by = 'team',
        ?int $userId = null,
        bool $notifyCustomer = true,
        ?int $priceFinal = null,
    ): Booking {
        $reason = $reason === null || trim($reason) === '' ? null : mb_substr(trim($reason), 0, 300);

        $from = DB::transaction(function () use ($booking, $to, $reason, $by, $userId, $priceFinal) {
            // Locked and read again: two people changing it at once can't both pass the check.
            $current = Booking::query()->lockForUpdate()->findOrFail($booking->id);
            $from = $current->status;
            if (! $from->canTransitionTo($to)) {
                throw new LogicException("A {$from->label()} booking can’t be marked {$to->label()}.");
            }
            if (in_array($to, [BookingStatus::Completed, BookingStatus::NoShow], true) && $current->starts_at->isFuture()) {
                throw new LogicException('This visit hasn’t started yet.');
            }

            $changes = ['status' => $to];
            if ($to === BookingStatus::Confirmed) {
                $changes['confirmed_at'] = now();
                // Confirmed where it is: that's the agreed time now.
                $changes['placeholder_time'] = false;
            } elseif ($to === BookingStatus::Completed) {
                $changes['completed_at'] = now();
            } elseif ($to === BookingStatus::NoShow) {
                $changes['completed_at'] = null;
            } elseif ($to === BookingStatus::Cancelled || $to === BookingStatus::Declined) {
                $changes += ['cancelled_at' => now(), 'cancelled_by' => $by, 'cancel_reason' => $reason];
            }
            // A booking that no longer holds its time needs no more attention.
            if (! $to->holdsSlot()) {
                $changes += ['needs_attention' => false, 'attention_reason' => null];
            }
            if ($priceFinal !== null && $priceFinal !== $current->price_final) {
                $changes['price_final'] = $priceFinal;
            }

            $booking->forceFill($changes)->save();
            $booking->record('status', array_filter(['from' => $from->value, 'to' => $to->value, 'reason' => $reason, 'by' => $by], fn ($value) => $value !== null), $userId);
            if (array_key_exists('price_final', $changes)) {
                $booking->record('price', ['price' => $priceFinal], $userId);
            }

            return $from;
        });

        BookingStatusChanged::dispatch($booking, $from, $to, $reason, $by, $notifyCustomer);

        return $booking;
    }
}
