<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Redirect extends Model
{
    protected $fillable = ['from_path', 'to_path', 'status_code'];

    /** Point `$from` at `$to`, keeping every old URL one hop away from a live page. */
    public static function record(string $from, string $to): void
    {
        // The destination is a live page again, so it must not redirect anywhere.
        static::query()->where('from_path', $to)->delete();
        // Old URLs that pointed at `$from` now go straight to `$to`.
        static::query()->where('to_path', $from)->update(['to_path' => $to]);
        static::query()->updateOrCreate(['from_path' => $from], ['to_path' => $to, 'status_code' => 301]);
    }
}
