<?php

namespace App\Console\Commands;

use App\Models\Booking;
use App\Models\TimeOff;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Closes the business on South Australia's public holidays
 * (`database/data/sa-public-holidays.php`): each one becomes whole-day time
 * off for every team, as if the owner had added it in Cleaners & hours. Days
 * already closed, and days gone by, are skipped, so it can run again after
 * next year's holidays are added. Bookings already on a new holiday are
 * flagged for the owner, never moved.
 */
class LoadPublicHolidays extends Command
{
    protected $signature = 'bookings:load-holidays';

    protected $description = 'Close the business on the South Australian public holidays listed in database/data';

    public function handle(): int
    {
        /** @var array<string, string> $holidays */
        $holidays = require database_path('data/sa-public-holidays.php');
        $added = 0;
        $flagged = 0;

        foreach ($holidays as $date => $name) {
            // Whole days, as the admin saves them: midnight to the next midnight, Adelaide time.
            $start = CarbonImmutable::parse($date);
            $end = $start->addDay();
            $closed = TimeOff::query()->whereNull('crew_id')->where('starts_at', '<=', $start)->where('ends_at', '>=', $end)->exists();
            if ($closed || ! $end->isFuture()) {
                continue;
            }

            $flagged += DB::transaction(function () use ($start, $end, $name) {
                TimeOff::query()->create(['crew_id' => null, 'starts_at' => $start, 'ends_at' => $end, 'reason' => $name]);

                $inside = Booking::query()->holdingSlot()->overlapping($start, $end);
                $count = (clone $inside)->count();
                // Bookings already flagged keep their first reason.
                $inside->where('needs_attention', false)->update(['needs_attention' => true, 'attention_reason' => mb_substr("The business is closed: {$name}.", 0, 200)]);

                return $count;
            });
            $added++;
        }

        $this->info("Added {$added} public ".($added === 1 ? 'holiday' : 'holidays').'.');
        if ($flagged > 0) {
            $this->warn("{$flagged} ".($flagged === 1 ? 'booking falls' : 'bookings fall').' on them and '.($flagged === 1 ? 'is' : 'are').' marked “Needs attention”.');
        }

        return self::SUCCESS;
    }
}
