<?php

namespace App\Http\Controllers\Admin;

use App\Content\PriceEstimator;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\PriceExtraRequest;
use App\Models\PriceExtra;
use App\Models\Service;
use App\Support\ContentCache;
use App\Support\Settings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/** Prices: whether prices show, recurring discounts and the extras (with their time). Hourly rates live on each service. */
class PriceController extends Controller
{
    public function index(): Response
    {
        $dollars = fn (?int $cents) => $cents === null ? null : $cents / 100;

        return Inertia::render('admin/prices/index', [
            'settings' => Settings::prices(),
            'extras' => PriceExtra::ordered()->get()->map(fn (PriceExtra $extra) => [
                'id' => $extra->id,
                'name' => $extra->name,
                'description' => $extra->description,
                'unit' => $extra->unit,
                'is_published' => $extra->is_published,
                'duration_minutes' => $extra->duration_minutes,
            ]),
            'services' => Service::ordered()->get()->map(fn (Service $service) => [
                'id' => $service->id,
                'title' => $service->title,
                'is_published' => $service->is_published,
                'hourly_rate' => $dollars($service->hourly_rate),
                'min_minutes' => $service->min_minutes,
                'price_from' => $dollars(PriceEstimator::minimumPrice($service)),
                'booking_fee' => $dollars($service->booking_fee),
            ]),
        ]);
    }

    public function updateSettings(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'public' => ['required', 'boolean'],
            'weekly_discount' => ['required', 'integer', 'min:0', 'max:50'],
            'fortnightly_discount' => ['required', 'integer', 'min:0', 'max:50'],
        ]);

        Settings::set([
            'prices.public' => (bool) $data['public'],
            'prices.weekly_discount' => (int) $data['weekly_discount'],
            'prices.fortnightly_discount' => (int) $data['fortnightly_discount'],
        ]);
        ContentCache::flush(); // the public price data is cached with the content

        return back()->with('success', $data['public'] ? 'Prices saved. They show on the website.' : 'Prices saved. They are hidden from the website.');
    }

    public function storeExtra(PriceExtraRequest $request): RedirectResponse
    {
        PriceExtra::create([...$request->extraData(), 'sort_order' => (PriceExtra::max('sort_order') ?? -1) + 1]);

        return back()->with('success', 'Extra added.');
    }

    public function updateExtra(PriceExtraRequest $request, PriceExtra $extra): RedirectResponse
    {
        $extra->update($request->extraData());

        return back()->with('success', 'Extra saved.');
    }

    public function reorderExtras(Request $request): RedirectResponse
    {
        $ids = $request->validate([
            'ids' => ['required', 'array'],
            'ids.*' => ['integer', 'distinct', 'exists:price_extras,id'],
        ])['ids'];

        DB::transaction(function () use ($ids) {
            foreach (array_values($ids) as $index => $id) {
                PriceExtra::whereKey($id)->update(['sort_order' => $index]);
            }
        });
        ContentCache::flush(); // mass updates fire no model events

        return back();
    }

    public function destroyExtra(PriceExtra $extra): RedirectResponse
    {
        $extra->delete();

        return back()->with('success', 'Extra deleted.');
    }
}
