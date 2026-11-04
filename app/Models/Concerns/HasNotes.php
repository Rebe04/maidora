<?php

namespace App\Models\Concerns;

use App\Models\Note;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/** Internal notes, deleted with the record (personal data never outlives it). */
trait HasNotes
{
    public static function bootHasNotes(): void
    {
        // A block, not an arrow function: a non-null return would stop the model's other `deleting` listeners.
        static::deleting(function (Model $model) {
            $model->notes()->delete();
        });
    }

    /** @return MorphMany<Note, $this> */
    public function notes(): MorphMany
    {
        return $this->morphMany(Note::class, 'notable');
    }
}
