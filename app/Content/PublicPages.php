<?php

namespace App\Content;

use App\Bookings\BookingQuote;
use App\Bookings\Preferences;
use App\Enums\BookingFrequency;
use App\Models\Category;
use App\Models\PriceExtra;
use App\Models\Service;
use App\Support\ContentCache;
use App\Support\Settings;
use InvalidArgumentException;

/**
 * What each editable page needs besides its content: the Inertia component
 * and the extra props (services, FAQs…). The public route and the admin's
 * live preview both render through here, so they never drift apart.
 */
class PublicPages
{
    public function __construct(
        private readonly ServiceRepository $services,
        private readonly FaqRepository $faqs,
        private readonly ServiceAreaRepository $areas,
        private readonly PageRepository $pages,
        private readonly PriceRepository $prices,
        private readonly BlogRepository $blog,
    ) {}

    public function component(string $key): string
    {
        return match ($key) {
            HomePage::KEY => 'home',
            ServicesPage::KEY => 'services',
            PricesPage::KEY => 'prices',
            AboutPage::KEY => 'about',
            CareersPage::KEY => 'careers',
            ContactPage::KEY => 'contact',
            BookPage::KEY => 'book',
            BlogPage::KEY => 'blog/index',
            PrivacyPage::KEY => 'privacy',
            default => throw new InvalidArgumentException("No public page for [{$key}]."),
        };
    }

    /** @return array<string, mixed> */
    public function props(string $key): array
    {
        $site = $this->site();

        return match ($key) {
            HomePage::KEY => [...$site, 'reviewUrl' => Settings::bookings()['review_url'], 'areas' => $this->areas->forChecker(), 'faqs' => $this->faqs->forHome(), 'latestPosts' => $this->pages->isHidden(BlogPage::KEY) ? [] : $this->blog->latest(3)],
            ServicesPage::KEY => [
                ...$site,
                'fromPrices' => $this->prices->fromPrices(),
                ...$this->sharedBlocks(),
            ],
            PricesPage::KEY => [
                ...$site,
                'prices' => $this->prices->public(),
                'faqs' => $this->faqs->forPrices(),
                ...$this->sharedBlocks(),
            ],
            AboutPage::KEY => [...$site, ...$this->sharedBlocks()],
            CareersPage::KEY => $site,
            ContactPage::KEY => $site,
            BookPage::KEY => [...$site, 'areas' => $this->areas->forChecker(), 'wizard' => $this->bookingWizard()],
            BlogPage::KEY => $this->blogIndexPage(null, 1),
            PrivacyPage::KEY => [...$site, 'updatedAt' => $this->pages->publishedAt(PrivacyPage::KEY)],
            default => $site,
        };
    }

    /**
     * Everything the blog index (or a category's page) needs, for one page of posts.
     *
     * @return array<string, mixed>
     */
    public function blogIndexPage(?Category $category, int $page): array
    {
        return [
            ...$this->site(),
            ...$this->blog->index($category, $page),
            'categories' => $this->blog->categories(),
            'category' => $category?->toLink(),
            ...$this->sharedBlocks(),
        ];
    }

    /**
     * An article page: the post, what to read next and the blog's copy around it.
     *
     * @param  array<string, mixed>  $post  `Post::toPublicArray()`.
     * @param  list<array<string, mixed>>  $related
     * @return array<string, mixed>
     */
    public function blogPost(array $post, array $related): array
    {
        return [...$this->site(), 'post' => $post, 'related' => $related, 'content' => $this->pages->content(BlogPage::KEY), ...$this->sharedBlocks()];
    }

    /**
     * The home sections reused by other pages (quote form, final call to
     * action), with the images they show, kept apart from the page's own.
     *
     * @return array{blocks: array<string, array<string, mixed>>, blockImages: array<int, array<string, mixed>>}
     */
    private function sharedBlocks(): array
    {
        $blocks = $this->pages->sharedBlocks();

        return [
            'blocks' => $blocks,
            'blockImages' => array_intersect_key($this->pages->homeImages(), array_flip(PageSchema::assetIds($blocks))),
        ];
    }

    /**
     * Props every public page's layout needs (header menu, footer, quote form).
     *
     * @return array{services: list<array<string, mixed>>, contact: array<string, string>, quoteForm: array{askDate: bool, askPriorities: bool, phoneRequired: bool, leadDays: int, minDate: string}}
     */
    public function site(): array
    {
        return [
            'services' => $this->services->published(),
            'contact' => Settings::publicContact(),
            'quoteForm' => Settings::quoteForm(),
            // Where "Book online" links show (with each service's `bookable`).
            'onlineBooking' => Settings::bookings()['enabled'],
        ];
    }

    /**
     * What the booking wizard offers: bookable services with their hours and
     * prices, published extras with their time, the room choices and the
     * booking rules a visitor needs to see. Prices are looked up in tables
     * worked out here (cached with the content), so changing hours, rooms or
     * extras shows the new price at once; availability comes from its own endpoint.
     *
     * @return array<string, mixed>
     */
    private function bookingWizard(): array
    {
        $settings = Settings::bookings();

        return [
            ...ContentCache::remember('booking:wizard', function () {
                $prices = Settings::prices();
                $extras = PriceExtra::published()->ordered()->get();
                // Every extra at once still has a price in the table.
                $longest = PriceEstimator::MAX_MINUTES + (int) $extras->sum('duration_minutes');
                $frequencies = array_column(BookingFrequency::cases(), 'value');

                return [
                    'services' => Service::published()->ordered()->where('is_bookable', true)->get()
                        ->map(fn (Service $service) => [
                            'id' => $service->id,
                            'slug' => $service->slug,
                            'title' => $service->title,
                            'asksFrequency' => $service->asks_frequency,
                            'hours' => PriceEstimator::options($service),
                            // Suggested minutes by `bedrooms|bathrooms`.
                            'suggested' => collect(PriceEstimator::BEDROOMS)->crossJoin(PriceEstimator::BATHROOMS)
                                ->mapWithKeys(fn (array $rooms) => [implode('|', $rooms) => BookingQuote::suggestedMinutes($service, ...$rooms)])
                                ->all(),
                            // Prices stay hidden until the owner shows them on the site.
                            'fee' => $prices['public'] && PriceEstimator::priced($service) ? $service->booking_fee : null,
                            'prices' => $prices['public'] ? PriceEstimator::table($service, $prices, $frequencies, BookingQuote::STEP_MINUTES, $longest) : [],
                        ])
                        ->all(),
                    'extras' => $extras
                        ->map(fn (PriceExtra $extra) => ['id' => $extra->id, 'name' => $extra->name, 'description' => $extra->description, 'minutes' => $extra->duration_minutes])
                        ->all(),
                ];
            }),
            'bedrooms' => PriceEstimator::BEDROOMS,
            'bathrooms' => PriceEstimator::BATHROOMS,
            'frequencies' => array_map(fn (BookingFrequency $frequency) => ['value' => $frequency->value, 'label' => $frequency->label()], BookingFrequency::cases()),
            'windows' => array_map(fn (array $window) => ['key' => $window['key'], 'label' => $window['label']], $settings['windows']),
            // The weekdays customers can choose, and the days they can ask to start on.
            'days' => $settings['days'],
            'firstDay' => Preferences::firstDay()->toDateString(),
            'lastDay' => Preferences::lastDay()->toDateString(),
            'terms' => $settings['terms'],
        ];
    }
}
