<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * A note on a quote, message, application, customer or booking. Only the office sees it,
 * except a booking's notes shared with its cleaner (`for_crew`): those, and the cleaner's
 * own, show on "My jobs".
 */
class Note extends Model
{
    protected $fillable = ['body', 'for_crew', 'user_id'];

    protected function casts(): array
    {
        return ['for_crew' => 'boolean'];
    }

    /** @return MorphTo<Model, $this> */
    public function notable(): MorphTo
    {
        return $this->morphTo();
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return array{id: int, body: string, forCrew: bool, author: ?string, userId: ?int, createdAt: string} */
    public function toAdminArray(): array
    {
        return [
            'id' => $this->id,
            'body' => $this->body,
            'forCrew' => $this->for_crew,
            'author' => $this->user?->name,
            'userId' => $this->user_id,
            'createdAt' => $this->created_at->toIso8601String(),
        ];
    }
}
