<?php

use App\Support\ContentCache;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Online bookings are requests the office arranges by phone (2026-12-21): the Book page's
 * default texts no longer promise a held time or moving it online. Pages are stored with their
 * defaults, so the old wording is updated where it is still the default: anything the owner
 * wrote themselves is left alone.
 */
return new class extends Migration
{
    /** [section, field, old default, new default] */
    private const TEXTS = [
        [
            'hero', 'intro',
            'Tell us about your home, pick a day and an arrival time, and we’ll take it from there. It takes about two minutes.',
            'Tell us about your home and the days and time that suit you, and we’ll call to arrange the rest. It takes about two minutes.',
        ],
        [
            'success', 'pending_body',
            'We’ll check our teams’ schedule and confirm your booking by email, usually within one business day. The time you chose is held for you meanwhile.',
            'We’ll call you, usually within one business day, to agree the day, the time and your cleaner. Then we’ll confirm your booking by email. Nothing is booked or charged until then.',
        ],
        [
            'guide', 'when_note',
            'Pick an arrival time that suits you. You can move or cancel it later from your confirmation email.',
            'Tell us what suits you: the days, an arrival time and when to start.',
        ],
    ];

    public function up(): void
    {
        $this->swap(false);
    }

    public function down(): void
    {
        $this->swap(true);
    }

    /** Old wording to new, or back again. */
    private function swap(bool $back): void
    {
        $page = DB::table('pages')->where('key', 'book')->first();
        if ($page === null) {
            return;
        }

        $changes = [];
        foreach (['content', 'draft_content'] as $column) {
            $content = $page->{$column} === null ? null : json_decode($page->{$column}, true);
            if (! is_array($content)) {
                continue;
            }
            $changed = false;
            foreach (self::TEXTS as [$section, $field, $old, $new]) {
                [$from, $to] = $back ? [$new, $old] : [$old, $new];
                if (($content[$section][$field] ?? null) === $from) {
                    $content[$section][$field] = $to;
                    $changed = true;
                }
            }
            if ($changed) {
                $changes[$column] = json_encode($content, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            }
        }

        if ($changes !== []) {
            DB::table('pages')->where('id', $page->id)->update($changes);
        }

        ContentCache::flush();
    }
};
