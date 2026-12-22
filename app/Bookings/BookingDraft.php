<?php

namespace App\Bookings;

use App\Enums\BookingFrequency;
use App\Enums\BookingSource;
use App\Enums\BookingStatus;
use App\Models\Address;
use App\Models\Customer;
use App\Models\Service;
use Carbon\CarbonImmutable;

/** Everything needed to place a booking, before a crew and time are found for it. */
final readonly class BookingDraft
{
    /**
     * @param  array<string, string>|null  $utm
     */
    public function __construct(
        public Customer $customer,
        public Address $address,
        public ?Service $service,
        public string $serviceTitle,
        public string $bedrooms,
        public string $bathrooms,
        public BookingFrequency $frequency,
        public BookingQuote $quote,
        public CarbonImmutable $date,
        public string $windowKey,
        public BookingStatus $status = BookingStatus::Pending,
        public BookingSource $source = BookingSource::Online,
        public ?string $customerNotes = null,
        public ?int $seriesId = null,
        public ?string $sourceUrl = null,
        public ?array $utm = null,
        public ?int $userId = null,
        // What a website customer asked for (a request the office arranges); null for the office's bookings.
        public ?Preferences $preferences = null,
    ) {}
}
