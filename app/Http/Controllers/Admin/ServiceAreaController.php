<?php

namespace App\Http\Controllers\Admin;

use App\Enums\Region;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ServiceAreaRequest;
use App\Models\ServiceArea;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class ServiceAreaController extends Controller
{
    public function index(): Response
    {
        $areas = ServiceArea::query()->orderBy('suburb')->get()->groupBy(fn (ServiceArea $area) => $area->region->value);

        return Inertia::render('admin/service-areas/index', [
            'regions' => array_map(fn (Region $region) => [
                'value' => $region->value,
                'label' => $region->label(),
                'areas' => ($areas[$region->value] ?? collect())->map(fn (ServiceArea $area) => [
                    'id' => $area->id,
                    'suburb' => $area->suburb,
                    'postcode' => $area->postcode,
                    'region' => $area->region->value,
                    'is_serviced' => $area->is_serviced,
                ])->values()->all(),
            ], Region::cases()),
        ]);
    }

    public function store(ServiceAreaRequest $request): RedirectResponse
    {
        $area = ServiceArea::create($request->validated());

        return back()->with('success', "{$area->suburb} added.");
    }

    public function update(ServiceAreaRequest $request, ServiceArea $area): RedirectResponse
    {
        $area->update($request->validated());

        return back()->with('success', "{$area->suburb} saved.");
    }

    public function destroy(ServiceArea $area): RedirectResponse
    {
        $area->delete();

        return back()->with('success', "{$area->suburb} removed.");
    }
}
