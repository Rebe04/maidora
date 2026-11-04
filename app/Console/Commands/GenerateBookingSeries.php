<?php

namespace App\Console\Commands;

use App\Bookings\SeriesGenerator;
use App\Enums\SeriesStatus;
use App\Models\BookingSeries;
use Illuminate\Console\Command;
use Throwable;

/** Plans the next visits of every active regular clean (scheduled daily). */
class GenerateBookingSeries extends Command
{
    protected $signature = 'bookings:generate-series';

    protected $description = 'Plan the upcoming visits of active regular cleans';

    public function handle(): int
    {
        $generator = SeriesGenerator::make();
        $created = 0;
        $failed = 0;

        BookingSeries::query()->where('status', SeriesStatus::Active)->each(function (BookingSeries $series) use ($generator, &$created, &$failed) {
            // One series' problem mustn't stop the others; it's reported and tried again tomorrow.
            try {
                $created += $generator->generate($series);
            } catch (Throwable $exception) {
                report($exception);
                $failed++;
            }
        });

        $this->info("Planned {$created} ".($created === 1 ? 'visit' : 'visits').'.');
        if ($failed > 0) {
            $this->error("{$failed} regular ".($failed === 1 ? 'clean' : 'cleans').' could not be planned (see the log).');

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
