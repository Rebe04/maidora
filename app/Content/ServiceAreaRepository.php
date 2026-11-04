<?php

namespace App\Content;

use App\Models\ServiceArea;
use App\Support\ContentCache;

class ServiceAreaRepository
{
    /**
     * Suburbs Maidora currently cleans, for the public suburb checker.
     *
     * @return list<array{suburb: string, postcode: string, region: string}>
     */
    public function forChecker(): array
    {
        return ContentCache::remember('areas:checker', fn () => ServiceArea::query()
            ->where('is_serviced', true)
            ->orderBy('suburb')
            ->get(['suburb', 'postcode', 'region'])
            ->map(fn (ServiceArea $area) => [
                'suburb' => $area->suburb,
                'postcode' => (string) $area->postcode,
                'region' => $area->region->value,
            ])
            ->all());
    }
}
