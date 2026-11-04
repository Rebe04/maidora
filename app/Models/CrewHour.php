<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A crew's working hours on one weekday (ISO: 1 = Monday … 7 = Sunday), as "HH:MM:SS". */
class CrewHour extends Model
{
    public $timestamps = false;

    protected $fillable = ['weekday', 'starts_at', 'ends_at'];

    protected function casts(): array
    {
        return [
            'weekday' => 'integer',
        ];
    }

    /** @return BelongsTo<Crew, $this> */
    public function crew(): BelongsTo
    {
        return $this->belongsTo(Crew::class);
    }
}
