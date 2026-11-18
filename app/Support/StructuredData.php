<?php

namespace App\Support;

/**
 * schema.org JSON-LD rendered in the Blade root template, built from the same
 * content the React pages receive.
 */
class StructuredData
{
    /**
     * HousekeepingService / LocalBusiness structured data.
     *
     * @param  list<array<string, mixed>>  $services  Published services (public shape).
     * @return array<string, mixed>
     */
    public static function business(array $services): array
    {
        $url = rtrim(config('app.url'), '/').'/';
        $business = Settings::business();

        return array_filter([
            '@context' => 'https://schema.org',
            '@type' => ['HousekeepingService', 'LocalBusiness'],
            '@id' => $url.'#business',
            'name' => $business['name'],
            'url' => $url,
            'logo' => $url.'favicon.svg',
            'image' => $url.'favicon.svg',
            'description' => 'Reliable domestic cleaning across Adelaide, including regular house cleaning, once-off cleaning, move-in and move-out cleaning, and event cleaning.',
            'email' => $business['email'],
            'telephone' => $business['phone'],
            'sameAs' => array_values(array_filter([$business['facebook'], $business['instagram']])) ?: null,
            'address' => array_filter([
                '@type' => 'PostalAddress',
                'streetAddress' => $business['street_address'] ?: null,
                'postalCode' => $business['postcode'] ?: null,
                'addressLocality' => $business['suburb'] ?: 'Adelaide',
                'addressRegion' => 'SA',
                'addressCountry' => 'AU',
            ]),
            'areaServed' => [
                '@type' => 'City',
                'name' => 'Adelaide',
            ],
            'hasOfferCatalog' => [
                '@type' => 'OfferCatalog',
                'name' => 'Domestic cleaning services',
                'itemListElement' => array_map(fn (array $service) => [
                    '@type' => 'Offer',
                    'itemOffered' => [
                        '@type' => 'Service',
                        'name' => $service['title'],
                        'url' => rtrim($url, '/').$service['path'],
                    ],
                ], $services),
            ],
        ]);
    }

    /**
     * FAQPage structured data. Only use it on pages where the same questions
     * are visible; null when there are none (an empty FAQPage is invalid).
     *
     * @param  list<array{question: string, answer: string}>  $faqs
     * @return array<string, mixed>|null
     */
    public static function faqs(array $faqs): ?array
    {
        if ($faqs === []) {
            return null;
        }

        return [
            '@context' => 'https://schema.org',
            '@type' => 'FAQPage',
            'mainEntity' => array_map(fn (array $faq) => [
                '@type' => 'Question',
                'name' => $faq['question'],
                'acceptedAnswer' => [
                    '@type' => 'Answer',
                    'text' => $faq['answer'],
                ],
            ], $faqs),
        ];
    }

    /**
     * Article structured data for a blog post (`Post::toPublicArray()` shape).
     *
     * @param  array<string, mixed>  $post
     * @return array<string, mixed>
     */
    public static function article(array $post): array
    {
        $url = rtrim(config('app.url'), '/');

        return array_filter([
            '@context' => 'https://schema.org',
            '@type' => 'BlogPosting',
            'headline' => $post['title'],
            'description' => $post['metaDescription'],
            'image' => isset($post['cover']['url']) ? (str_starts_with($post['cover']['url'], 'http') ? $post['cover']['url'] : $url.$post['cover']['url']) : null,
            'datePublished' => $post['publishedAt'],
            'dateModified' => $post['updatedAt'] ?? $post['publishedAt'],
            'mainEntityOfPage' => $url.$post['path'],
            'author' => ['@type' => 'Organization', 'name' => Settings::business()['name'], 'url' => $url.'/'],
            'publisher' => ['@id' => $url.'/#business'],
            'articleSection' => $post['category']['name'] ?? null,
        ]);
    }

    /**
     * BreadcrumbList for a trail of `[label => path]`.
     *
     * @param  array<string, string>  $trail
     * @return array<string, mixed>
     */
    public static function breadcrumbs(array $trail): array
    {
        $url = rtrim(config('app.url'), '/');
        $items = [];

        foreach (array_keys($trail) as $index => $label) {
            $items[] = ['@type' => 'ListItem', 'position' => $index + 1, 'name' => $label, 'item' => $url.$trail[$label]];
        }

        return ['@context' => 'https://schema.org', '@type' => 'BreadcrumbList', 'itemListElement' => $items];
    }
}
