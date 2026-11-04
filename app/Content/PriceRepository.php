<?php

namespace App\Content;

use App\Models\PriceExtra;
use App\Models\Service;
use App\Support\ContentCache;
use App\Support\Settings;

class PriceRepository
{
    /**
     * Everything the public pages show about prices. While prices are hidden
     * (the default until the owner enters real figures) there are no amounts
     * at all: no services, so the page can still list the extras and their time.
     *
     * @return array{
     *     visible: bool,
     *     discounts: array{weekly: int, fortnightly: int},
     *     services: array<string, array{from: int, rateCard: string, table: array<string, int>}>,
     *     extras: list<array{name: string, description: string|null, unit: string|null, minutes: int}>
     * }
     */
    public function public(): array
    {
        return ContentCache::remember('prices:public', function () {
            $settings = Settings::prices();
            $visible = $settings['public'];
            $services = [];

            if ($visible) {
                foreach (Service::published()->ordered()->whereNotNull('hourly_rate')->get() as $service) {
                    $table = PriceEstimator::table($service, $settings, [...PriceEstimator::RECURRING, PriceEstimator::ONCE]);
                    // The lowest price for the minimum hours, booking fee aside.
                    $services[$service->slug] = ['from' => min($table), 'rateCard' => (string) PriceEstimator::rateCard($service), 'table' => $table];
                }
            }

            return [
                'visible' => $visible,
                'discounts' => $visible
                    ? ['weekly' => $settings['weekly_discount'], 'fortnightly' => $settings['fortnightly_discount']]
                    : ['weekly' => 0, 'fortnightly' => 0],
                'services' => $services,
                'extras' => PriceExtra::published()->ordered()->get()
                    ->map(fn (PriceExtra $extra) => $extra->toPublicArray())
                    ->values()->all(),
            ];
        });
    }

    /**
     * Each priced service's lowest "from" price, by slug (cards and menus).
     *
     * @return array<string, int>
     */
    public function fromPrices(): array
    {
        return array_map(fn (array $service) => $service['from'], $this->public()['services']);
    }
}
