<?php

namespace App\Http\Controllers\Admin;

use App\Content\ReservedSlugs;
use App\Enums\ServiceIcon;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ServiceRequest;
use App\Models\Faq;
use App\Models\Service;
use App\Support\ContentCache;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class ServiceController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('admin/services/index', [
            'services' => Service::ordered()->with('image.media')->get()->map(fn (Service $service) => [
                'id' => $service->id,
                'title' => $service->title,
                'slug' => $service->slug,
                'path' => $service->path(),
                'tag' => $service->tag,
                'icon' => $service->icon->value,
                'is_published' => $service->is_published,
                'thumb' => $service->image?->getFirstMedia('file')?->getUrl('thumb'),
            ]),
        ]);
    }

    public function create(): Response
    {
        return $this->form(null);
    }

    public function edit(Service $service): Response
    {
        return $this->form($service);
    }

    public function store(ServiceRequest $request): RedirectResponse
    {
        $service = DB::transaction(function () use ($request) {
            $service = Service::create([
                ...$request->serviceData(),
                'sort_order' => (Service::max('sort_order') ?? -1) + 1,
            ]);
            $this->syncFaqs($service, $request->validated('faq_ids'));

            return $service;
        });

        return redirect()->route('admin.services.edit', $service)->with('success', 'Service created.');
    }

    public function update(ServiceRequest $request, Service $service): RedirectResponse
    {
        DB::transaction(function () use ($request, $service) {
            $service->update($request->serviceData());
            $this->syncFaqs($service, $request->validated('faq_ids'));
        });

        return back()->with('success', 'Service saved.');
    }

    public function reorder(Request $request): RedirectResponse
    {
        $ids = $request->validate([
            'ids' => ['required', 'array'],
            'ids.*' => ['integer', 'distinct', 'exists:services,id'],
        ])['ids'];

        DB::transaction(function () use ($ids) {
            foreach (array_values($ids) as $index => $id) {
                Service::whereKey($id)->update(['sort_order' => $index]);
            }
        });
        ContentCache::flush(); // mass updates fire no model events

        return back();
    }

    public function publish(Request $request, Service $service): RedirectResponse
    {
        $service->update($request->validate(['is_published' => ['required', 'boolean']]));

        return back()->with('success', $service->is_published ? 'Service published.' : 'Service hidden from the website.');
    }

    public function destroy(Service $service): RedirectResponse
    {
        $service->delete();

        return redirect()->route('admin.services.index')->with('success', 'Service deleted.');
    }

    private function form(?Service $service): Response
    {
        $service?->load(['faqs', 'image.media', 'beforeImage.media', 'afterImage.media']);

        return Inertia::render('admin/services/edit', [
            'service' => $service ? [
                'id' => $service->id,
                'slug' => $service->slug,
                'path' => $service->path(),
                'title' => $service->title,
                'short_title' => $service->short_title,
                'heading' => $service->heading,
                'tag' => $service->tag,
                'summary' => $service->summary,
                'cta' => $service->cta,
                'icon' => $service->icon->value,
                'asks_frequency' => $service->asks_frequency,
                'hourly_rate' => $service->hourly_rate === null ? null : $service->hourly_rate / 100,
                'min_minutes' => $service->min_minutes,
                'price_from' => $service->price_from === null ? null : $service->price_from / 100,
                'booking_fee' => $service->booking_fee / 100,
                'highlights' => $service->highlights,
                'checklist' => $service->checklist ?? [],
                'image' => $service->image?->toImage(),
                'before_image' => $service->beforeImage?->toImage(),
                'after_image' => $service->afterImage?->toImage(),
                'faq_ids' => $service->faqs->pluck('id'),
                'seo_title' => $service->seo_title,
                'meta_description' => $service->meta_description,
                'is_published' => $service->is_published,
                'is_bookable' => $service->is_bookable,
                'duration_base' => $service->duration_base,
                'duration_per_bedroom' => $service->duration_per_bedroom,
                'duration_per_bathroom' => $service->duration_per_bathroom,
            ] : null,
            'allFaqs' => Faq::ordered()->get(['id', 'question', 'is_published']),
            'icons' => array_column(ServiceIcon::cases(), 'value'),
            'reservedSlugs' => ReservedSlugs::ALL,
        ]);
    }

    /** @param  list<int>  $ids  FAQ ids in display order. */
    private function syncFaqs(Service $service, array $ids): void
    {
        $service->faqs()->sync(collect($ids)->values()->mapWithKeys(fn (int $id, int $index) => [$id => ['sort_order' => $index]])->all());
        DB::afterCommit(fn () => ContentCache::flush()); // pivot changes fire no model events
    }
}
