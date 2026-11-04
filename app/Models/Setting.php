<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A single key/value site setting. Read and write through App\Support\Settings,
 * which caches the whole set.
 */
class Setting extends Model
{
    protected $fillable = ['key', 'value'];

    protected function casts(): array
    {
        return [
            'value' => 'json',
        ];
    }
}
