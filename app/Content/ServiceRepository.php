<?php

namespace App\Content;

use App\Models\Service;
use App\Support\ContentCache;
use Illuminate\Support\Arr;

class ServiceRepository
{
    /** @return list<array<string, mixed>> Published services without their FAQs (cards, nav, footer). */
    public function published(): array
    {
        return array_map(fn (array $service) => Arr::except($service, 'faqs'), $this->all());
    }

    /** @return array<string, mixed>|null A published service with its FAQs. */
    public function find(string $slug): ?array
    {
        return collect($this->all())->firstWhere('slug', $slug);
    }

    /** @return list<string> */
    public function slugs(): array
    {
        return array_column($this->all(), 'slug');
    }

    /** @return list<array<string, mixed>> */
    private function all(): array
    {
        return ContentCache::remember('services', fn () => Service::published()->ordered()->with(['faqs', 'image.media', 'beforeImage.media', 'afterImage.media'])->get()
            ->map(fn (Service $service) => $service->toPublicArray())
            ->all());
    }
}
