<?php

namespace App\Console\Commands;

use App\Bookings\BookingMailer;
use App\Mail\Bookings\DailyJobsDigest;
use App\Models\Crew;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

/** Emails the team the day's cleans each morning (nothing on a day with nothing to say). */
class SendDailyJobsDigest extends Command
{
    protected $signature = 'bookings:daily-digest';

    protected $description = 'Email the team today’s cleans';

    public function handle(): int
    {
        // Until bookings are in use, there's nothing to send.
        if (! Crew::query()->exists()) {
            return self::SUCCESS;
        }

        $digest = DailyJobsDigest::for(CarbonImmutable::today());
        if ($digest->isEmpty()) {
            $this->info('Nothing today.');

            return self::SUCCESS;
        }

        BookingMailer::toTeam($digest);
        $this->info('Sent today’s cleans.');

        return self::SUCCESS;
    }
}
