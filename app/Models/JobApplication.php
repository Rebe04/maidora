<?php

namespace App\Models;

use App\Enums\ApplicationStatus;
use App\Models\Concerns\HasNotes;
use App\Support\Settings;
use Database\Factories\JobApplicationFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Prunable;
use Illuminate\Support\Facades\Storage;

/** An application from the Careers page, reviewed from the admin's inbox. */
class JobApplication extends Model
{
    /** @use HasFactory<JobApplicationFactory> */
    use HasFactory, HasNotes, Prunable;

    /** Days of the availability grid, in display order. */
    public const DAYS = ['mon' => 'Monday', 'tue' => 'Tuesday', 'wed' => 'Wednesday', 'thu' => 'Thursday', 'fri' => 'Friday', 'sat' => 'Saturday', 'sun' => 'Sunday'];

    /** Slots of each day. */
    public const SLOTS = ['am' => 'morning', 'pm' => 'afternoon'];

    public const POLICE_CHECK = ['yes' => 'Has a current police check', 'willing' => 'Willing to get one', 'no' => 'No'];

    /** CVs are stored on this private disk; they are only downloaded through a signed admin URL. */
    public const CV_DISK = 'local';

    protected $fillable = [
        'name', 'email', 'phone', 'suburb', 'availability', 'experience',
        'right_to_work', 'has_licence', 'has_car', 'police_check',
        'cv_path', 'cv_name', 'status', 'source_url',
    ];

    protected $attributes = [
        'status' => 'new',
    ];

    protected function casts(): array
    {
        return [
            'availability' => 'array',
            'right_to_work' => 'boolean',
            'has_licence' => 'boolean',
            'has_car' => 'boolean',
            'status' => ApplicationStatus::class,
        ];
    }

    /** How many months applications (and their CVs) are kept: the owner's choice in Forms settings. */
    public static function retentionMonths(): int
    {
        return Settings::forms()['application']['retention_months'];
    }

    /** Run daily by `model:prune` (routes/console.php); each delete also removes the CV and the notes. */
    public function prunable(): Builder
    {
        return static::where('created_at', '<', now()->subMonths(self::retentionMonths()));
    }

    protected static function booted(): void
    {
        // Personal data: the CV goes with the application.
        static::deleted(function (JobApplication $application) {
            if ($application->cv_path) {
                Storage::disk(self::CV_DISK)->delete($application->cv_path);
            }
        });
    }

    /**
     * Keeps only known days and slots, in grid order, dropping empty days.
     *
     * @param  array<string, list<string>>  $availability
     * @return array<string, list<string>>
     */
    public static function normaliseAvailability(array $availability): array
    {
        $normalised = [];

        foreach (array_keys(self::DAYS) as $day) {
            // Non-strings are ignored, so forged nested input can't reach `array_intersect`.
            $given = array_filter((array) ($availability[$day] ?? []), 'is_string');
            $slots = array_values(array_intersect(array_keys(self::SLOTS), $given));

            if ($slots !== []) {
                $normalised[$day] = $slots;
            }
        }

        return $normalised;
    }

    /**
     * One line per day, e.g. "Monday: morning, afternoon", for the notification email.
     * Re-sorted because MySQL's JSON column stores object keys in its own order.
     *
     * @return list<string>
     */
    public function availabilityLines(): array
    {
        $lines = [];

        foreach (self::normaliseAvailability($this->availability ?? []) as $day => $slots) {
            $lines[] = self::DAYS[$day].': '.implode(', ', array_map(fn (string $slot) => self::SLOTS[$slot], $slots));
        }

        return $lines;
    }
}
