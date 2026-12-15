<?php

use App\Support\ContentCache;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * "Careers" is now "Join Our Team" (2026-12-14; the page stays at /careers).
 * Pages are stored with their defaults, so the old wording is updated where it
 * is still the default: anything the owner wrote themselves is left alone.
 */
return new class extends Migration
{
    /** [page key, section, field, old default, new default] */
    private const TEXTS = [
        ['careers', 'hero', 'eyebrow', 'Careers', 'Join Our Team'],
        ['about', 'links', 'careers_cta', 'See Careers', 'Apply to Join'],
    ];

    private const SEO_TITLE = ['Cleaning Jobs in Adelaide | Careers at Maidora', 'Cleaning Jobs in Adelaide | Join Our Team at Maidora'];

    private const TITLE = ['Careers', 'Join Our Team'];

    public function up(): void
    {
        $this->rename(false);
    }

    public function down(): void
    {
        $this->rename(true);
    }

    /** Old wording to new, or back again. */
    private function rename(bool $back): void
    {
        $pair = fn (string $old, string $new) => $back ? [$new, $old] : [$old, $new];

        foreach (self::TEXTS as [$key, $section, $field, $old, $new]) {
            [$from, $to] = $pair($old, $new);

            $page = DB::table('pages')->where('key', $key)->first();
            if ($page === null) {
                continue;
            }

            $changes = [];
            foreach (['content', 'draft_content'] as $column) {
                $content = $page->{$column} === null ? null : json_decode($page->{$column}, true);
                if (is_array($content) && ($content[$section][$field] ?? null) === $from) {
                    $content[$section][$field] = $to;
                    $changes[$column] = json_encode($content, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                }
            }

            if ($changes !== []) {
                DB::table('pages')->where('id', $page->id)->update($changes);
            }
        }

        [$fromSeo, $toSeo] = $pair(...self::SEO_TITLE);
        DB::table('pages')->where('key', 'careers')->where('seo_title', $fromSeo)->update(['seo_title' => $toSeo]);

        [$fromTitle, $toTitle] = $pair(...self::TITLE);
        DB::table('pages')->where('key', 'careers')->where('title', $fromTitle)->update(['title' => $toTitle]);

        ContentCache::flush();
    }
};
