<?php

namespace App\Content;

use App\Models\Faq;
use App\Support\ContentCache;

class FaqRepository
{
    /** @return list<array{question: string, answer: string}> */
    public function forHome(): array
    {
        return ContentCache::remember('faqs:home', fn () => Faq::published()->where('show_on_home', true)->ordered()->get()
            ->map(fn (Faq $faq) => $faq->toPublicArray())
            ->all());
    }

    /** @return list<array{question: string, answer: string}> */
    public function forPrices(): array
    {
        return ContentCache::remember('faqs:prices', fn () => Faq::published()->where('show_on_prices', true)->ordered()->get()
            ->map(fn (Faq $faq) => $faq->toPublicArray())
            ->all());
    }
}
