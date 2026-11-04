<?php

namespace App\Mail\Bookings;

use App\Support\Settings;

/** After the clean: thanks, and a link to leave a review when the business has one. */
class BookingThanks extends CustomerBookingMail
{
    protected function subjectLine(): string
    {
        return 'Thanks for having us';
    }

    protected function headline(?string $firstName): string
    {
        return 'Thanks for having us'.($firstName ? ", {$firstName}" : '').'.';
    }

    protected function introText(): string
    {
        return 'We hope you’re enjoying your clean home. If anything isn’t right, reply to this email and we’ll make it right.';
    }

    protected function action(): ?array
    {
        $review = Settings::bookings()['review_url'];

        return $review ? ['url' => $review, 'label' => 'Leave us a review'] : null;
    }

    protected function rows(): array
    {
        return array_intersect_key(parent::rows(), array_flip(['Booking', 'Service', 'Day', 'Price']));
    }
}
