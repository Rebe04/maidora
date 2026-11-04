<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/** An internal note on a quote, message or application; only the team sees it. */
class Note extends Model
{
    protected $fillable = ['body', 'user_id'];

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

    /** @return array{id: int, body: string, author: ?string, userId: ?int, createdAt: string} */
    public function toAdminArray(): array
    {
        return [
            'id' => $this->id,
            'body' => $this->body,
            'author' => $this->user?->name,
            'userId' => $this->user_id,
            'createdAt' => $this->created_at->toIso8601String(),
        ];
    }
}
