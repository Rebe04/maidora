<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Time a crew can't work; without a crew, the whole business is closed (public holidays). */
class TimeOff extends Model
{
    protected $table = 'time_off';

    protected $fillable = ['crew_id', 'starts_at', 'ends_at', 'reason'];

    protected function casts(): array
    {
        return [
            'crew_id' => 'integer',
            'starts_at' => 'immutable_datetime',
            'ends_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<Crew, $this> */
    public function crew(): BelongsTo
    {
        return $this->belongsTo(Crew::class);
    }

    /** Time off that overlaps [$from, $to). */
    public function scopeOverlapping(Builder $query, \DateTimeInterface $from, \DateTimeInterface $to): void
    {
        $query->where('starts_at', '<', $to)->where('ends_at', '>', $from);
    }
}
