<?php

namespace App\Content;

use App\Rules\AssetHasAltText;
use Illuminate\Validation\Rule;

/**
 * The editable schema of the home page. Mirrored by `HomeContent` in
 * `resources/js/types/content.ts` and the editor's field config in
 * `resources/js/components/admin/page-fields/home.ts`; change all three together.
 */
class HomePage extends PageSchema
{
    public const KEY = 'home';

    public const TITLE = 'Home';

    public const PATH = '/';

    /**
     * Sections the owner may hide: all but the hero and the service cards. Links
     * to a hidden section move elsewhere (quote buttons go to online booking or
     * Contact, footer links to it disappear).
     */
    public const HIDEABLE = ['ticker', 'reviews', 'clients', 'approach', 'scope', 'why', 'steps', 'areas', 'quote', 'faqs', 'blog', 'final_cta'];

    /** Rooms of the "Room by Room" explorer a checklist task can belong to. */
    public const ROOMS = ['kitchen', 'bathroom', 'living', 'floors', 'whole'];

    /** Star ratings a review can show. */
    public const RATINGS = ['5', '4', '3'];

    public const ITEM_SHAPES = [
        'reviews.items' => ['name' => '', 'location' => '', 'service' => '', 'rating' => '5', 'text' => ''],
    ];

    /**
     * Client logos shown at launch (`database/seeders/clients/{file}.png`,
     * placed by `ClientLogoSeeder`): organisations the owner's team already cleans for.
     */
    public const CLIENT_LOGOS = [
        'barnacle-bill' => 'Barnacle Bill',
        'gratis-home-care' => 'Gratis Home Care',
        'mnd-south-australia' => 'MND South Australia',
        'holdfast-tennis-club' => 'Holdfast Tennis Club',
        'automatic-solutions' => 'Automatic Solutions Australia',
        'kordamentha' => 'KordaMentha',
        'blissana' => 'Blissana Remedial Massage Therapy',
        'ctc' => 'CTC',
        'three-pillar-coaching' => 'Three Pillar Coaching',
        'impulse-boutique-lumiere-collective' => 'Impulse Boutique & Lumière Collective',
        'key-rentals' => 'Key Rentals Property Management',
        'lifestyle-sa' => 'Lifestyle SA',
        'mastec' => 'Mastec',
    ];

    public const SEO_DEFAULTS = [
        'title' => 'House Cleaning Adelaide | Maidora Cleaning Services',
        'description' => 'Looking for reliable house cleaning in Adelaide? Maidora offers regular, once-off, move-in/out and event cleaning. Request a tailored quote today.',
    ];

    /**
     * @return array<string, array<string, mixed>>
     */
    public static function defaults(): array
    {
        return [
            'hero' => [
                'eyebrow' => 'Domestic Cleaning Services Across Adelaide',
                'title' => 'House Cleaning in Adelaide,',
                'title_emphasis' => 'Made Around Your Life',
                'tagline' => 'A cleaner home. A lighter week. More time for everything else.',
                'intro' => 'Maidora provides reliable domestic cleaning across Adelaide, including regular house cleaning, once-off cleaning, move-in and move-out cleaning, and event cleaning—all tailored to your home, schedule and priorities.',
                'primary_cta' => 'Get a Tailored Quote',
                'secondary_cta' => 'Explore Our Services',
                'badges' => ['Regular and once-off options', 'Clear cleaning scope', 'Adelaide metropolitan service'],
                'image' => null,
            ],
            // Shown right after the hero; hidden on its own until the first review is added.
            'reviews' => [
                'visible' => true,
                'eyebrow' => 'Reviews',
                'title' => 'What Adelaide Households Say',
                'intro' => 'Real feedback from the homes we clean across Adelaide.',
                'link' => 'Read more reviews',
                'items' => [],
            ],
            // Hidden on its own while no logo has an image.
            'clients' => [
                'visible' => true,
                'eyebrow' => 'Trusted locally',
                'title' => 'Trusted by Adelaide Businesses',
                'intro' => 'The team behind Maidora also looks after these Adelaide businesses and organisations.',
                'logos' => array_map(fn (string $name) => ['name' => $name, 'url' => '', 'image' => null], array_values(self::CLIENT_LOGOS)),
            ],
            'ticker' => [
                'visible' => true,
                'items' => ['Regular cleaning', 'Once-off cleaning', 'Move-in & move-out cleaning', 'Event cleaning', 'Across metropolitan Adelaide'],
            ],
            'approach' => [
                'visible' => true,
                'eyebrow' => 'Our approach',
                'title' => 'A Clean Home Should Give You Time Back',
                'quote' => 'Home should be where you relax—not where you spend every spare hour cleaning.',
                'body' => 'Maidora helps Adelaide households maintain cleaner, more comfortable homes without adding more pressure to their week. Whether you need ongoing help or support for a particular occasion, we’ll create a cleaning plan that reflects what matters most to you.',
                'not_list' => ['No confusing packages.', 'No unnecessary extras.'],
                'promise' => 'Just the right cleaning service for your home.',
                'cta' => 'Find the Right Cleaning Service',
                'image' => null,
            ],
            'services' => [
                'eyebrow' => 'Our services',
                'title' => 'Domestic Cleaning Services Across Adelaide',
                'intro' => 'From everyday upkeep to life’s bigger transitions, Maidora offers flexible home cleaning services designed for real households and real schedules.',
                'help_title' => 'Not Sure Which Service You Need?',
                'help_body' => 'Tell us about your home and what you would like cleaned. We’ll help you select the most suitable Maidora service.',
                'help_cta' => 'Help Me Choose',
            ],
            'scope' => [
                'visible' => true,
                'eyebrow' => 'What’s included',
                'title' => 'Thoughtful Cleaning, Room by Room',
                'service_title' => 'What Your Clean Can Include',
                'intro' => 'Every Maidora service is tailored to the agreed cleaning scope. Depending on your chosen service, common cleaning tasks may include the items on this list.',
                'promise' => 'You’ll know what is included before your cleaning appointment begins.',
                'cta' => 'Request a Cleaning Quote',
                'card_title' => 'Cleaning scope',
                'card_note' => 'Agreed with you before each service',
                'tasks' => [
                    ['task' => 'Kitchen surfaces and accessible appliance exteriors', 'area' => 'Kitchen', 'room' => 'kitchen'],
                    ['task' => 'Bathroom, shower, bath and toilet cleaning', 'area' => 'Bathrooms', 'room' => 'bathroom'],
                    ['task' => 'Dusting accessible surfaces', 'area' => 'Throughout', 'room' => 'whole'],
                    ['task' => 'Vacuuming carpets and rugs', 'area' => 'Floors', 'room' => 'floors'],
                    ['task' => 'Mopping hard floors', 'area' => 'Floors', 'room' => 'floors'],
                    ['task' => 'Bedroom and living-area cleaning', 'area' => 'Bedrooms & living', 'room' => 'living'],
                    ['task' => 'General tidying of agreed areas', 'area' => 'Agreed areas', 'room' => 'whole'],
                ],
                'extra_task' => 'Additional tasks arranged before the service',
                'extra_label' => 'By arrangement',
            ],
            'why' => [
                'visible' => true,
                'eyebrow' => 'Why Maidora',
                'title' => 'Why Adelaide Households Choose Maidora',
                'cta' => 'Experience the Maidora Difference',
                'image' => null,
                'reasons' => [
                    ['title' => 'Cleaning That Fits Your Home', 'body' => 'Your home, lifestyle and cleaning priorities are different from everyone else’s. Maidora takes the time to understand what you need before recommending a service.'],
                    ['title' => 'Clear From the Beginning', 'body' => 'We confirm the cleaning scope before the job, helping you understand what will be completed and what may require additional time.'],
                    ['title' => 'Flexible Cleaning Options', 'body' => 'Choose regular, once-off, moving or event cleaning based on what suits your household.'],
                    ['title' => 'Attention Where It Matters', 'body' => 'Tell us which rooms or tasks need the most attention, and we’ll use that information to shape your cleaning plan.'],
                    ['title' => 'Local Adelaide Service', 'body' => 'Maidora is focused on serving homes throughout Adelaide and the surrounding metropolitan area.'],
                ],
            ],
            'steps' => [
                'visible' => true,
                'eyebrow' => 'How it works',
                'title' => 'How Maidora Works',
                'cta' => 'Start My Quote',
                'steps' => [
                    ['title' => 'Choose Your Cleaning Service', 'body' => 'Select regular, once-off, move-in/out or event cleaning.', 'image' => null],
                    ['title' => 'Tell Us About Your Home', 'body' => 'Provide your suburb, property size, preferred timing and cleaning priorities.', 'image' => null],
                    ['title' => 'Receive a Tailored Quote', 'body' => 'We’ll review the information and provide a quote based on the cleaning service required.', 'image' => null],
                    ['title' => 'Come Home to Clean', 'body' => 'Maidora takes care of the cleaning so you can spend your time somewhere better.', 'image' => null],
                ],
            ],
            'areas' => [
                'visible' => true,
                'eyebrow' => 'Service areas',
                'title' => 'House Cleaning Throughout Adelaide',
                'paragraphs' => [
                    'Maidora provides domestic cleaning services across Adelaide and surrounding metropolitan suburbs.',
                    'We support households throughout Adelaide’s western, northern, eastern and southern suburbs, subject to scheduling and cleaner availability.',
                ],
                'note' => 'Enter your suburb when requesting a quote and we’ll confirm whether Maidora currently services your area.',
                'cta' => 'Check My Suburb',
                'map_caption' => 'Illustrative map. Availability is confirmed for each suburb.',
            ],
            'quote' => [
                'visible' => true,
                'eyebrow' => 'Get a tailored quote',
                'title' => 'Tell Us About Your Home',
                'intro' => 'Tell us what you need cleaned, when you need it and where you are located. We’ll help you choose the right service and prepare a tailored quote for your home.',
                'next_steps' => [
                    'Share your suburb, property size, timing and priorities.',
                    'We review the details and confirm your cleaning scope.',
                    'You receive a quote based on the service required.',
                ],
                'privacy_note' => 'Your details are only used to respond to your request.',
                'success_title' => 'Thank you — we’ve got it.',
                'success_body' => 'We’ll review the details about your home and be in touch with a tailored quote. If your suburb is outside our current area, we’ll let you know.',
            ],
            'faqs' => [
                'visible' => true,
                'eyebrow' => 'FAQs',
                'title' => 'Frequently Asked Questions',
                'intro' => 'Can’t see your question? Add it to your quote request and we’ll answer it when we get back to you.',
                'link' => 'Ask in your quote request',
            ],
            // The three newest articles; hidden on its own while the blog is empty.
            'blog' => [
                'visible' => true,
                'eyebrow' => 'From the blog',
                'title' => 'Tips for a Calmer Home',
                'cta' => 'Read the Blog',
            ],
            'final_cta' => [
                'visible' => true,
                'kicker' => 'Ready for a Cleaner Home?',
                'title' => 'Let Maidora Give You More Time for What Matters',
                'body' => 'Tell us what you need cleaned, when you need it and where you are located. We’ll help you choose the right service and prepare a tailored quote for your home.',
                'primary_cta' => 'Get My Cleaning Quote',
                'secondary_cta' => 'Explore Cleaning Services',
                'items' => ['Regular cleaning', 'Once-off cleaning', 'Move-in/out cleaning', 'Event cleaning'],
                'image' => null,
            ],
        ];
    }

    /**
     * Drafts may be incomplete; publishing requires every field. Images are
     * always optional, but a published image must carry alt text.
     *
     * @return array<string, array<int, mixed>>
     */
    public static function rules(bool $draft = false): array
    {
        $text = fn (int $max) => [$draft ? 'nullable' : 'required', 'string', "max:{$max}"];
        $list = fn (int $max) => $draft ? ['nullable', 'array', "max:{$max}"] : ['required', 'array', 'min:1', "max:{$max}"];
        $visible = ['required', 'boolean'];
        $image = ['nullable', 'integer', 'exists:assets,id', ...($draft ? [] : [new AssetHasAltText])];

        return [
            'content.hero.eyebrow' => $text(80),
            'content.hero.title' => $text(80),
            'content.hero.title_emphasis' => $text(60),
            'content.hero.tagline' => $text(140),
            'content.hero.intro' => $text(400),
            'content.hero.primary_cta' => $text(40),
            'content.hero.secondary_cta' => $text(40),
            'content.hero.badges' => $list(4),
            'content.hero.badges.*' => $text(50),
            'content.hero.image' => $image,

            // Reviews and logos may be emptied: their sections then hide on their own.
            'content.reviews.visible' => $visible,
            'content.reviews.eyebrow' => $text(40),
            'content.reviews.title' => $text(100),
            'content.reviews.intro' => ['nullable', 'string', 'max:250'],
            'content.reviews.link' => $text(40),
            'content.reviews.items' => ['nullable', 'array', 'max:12'],
            'content.reviews.items.*' => ['array'],
            'content.reviews.items.*.name' => $text(60),
            'content.reviews.items.*.location' => ['nullable', 'string', 'max:60'],
            'content.reviews.items.*.service' => ['nullable', 'string', 'max:60'],
            'content.reviews.items.*.rating' => [$draft ? 'nullable' : 'required', Rule::in(self::RATINGS)],
            'content.reviews.items.*.text' => $text(600),

            'content.clients.visible' => $visible,
            'content.clients.eyebrow' => $text(40),
            'content.clients.title' => $text(100),
            'content.clients.intro' => ['nullable', 'string', 'max:250'],
            'content.clients.logos' => ['nullable', 'array', 'max:24'],
            'content.clients.logos.*' => ['array'],
            'content.clients.logos.*.name' => $text(80),
            'content.clients.logos.*.url' => ['nullable', 'url:http,https', 'max:255'],
            'content.clients.logos.*.image' => $image,

            'content.ticker.visible' => $visible,
            'content.ticker.items' => $list(8),
            'content.ticker.items.*' => $text(50),

            'content.approach.visible' => $visible,
            'content.approach.eyebrow' => $text(40),
            'content.approach.title' => $text(100),
            'content.approach.quote' => $text(200),
            'content.approach.body' => $text(500),
            'content.approach.not_list' => $list(4),
            'content.approach.not_list.*' => $text(80),
            'content.approach.promise' => $text(100),
            'content.approach.cta' => $text(40),
            'content.approach.image' => $image,

            'content.services.eyebrow' => $text(40),
            'content.services.title' => $text(100),
            'content.services.intro' => $text(300),
            'content.services.help_title' => $text(80),
            'content.services.help_body' => $text(250),
            'content.services.help_cta' => $text(40),

            'content.scope.visible' => $visible,
            'content.scope.eyebrow' => $text(40),
            'content.scope.title' => $text(100),
            'content.scope.service_title' => $text(100),
            'content.scope.intro' => $text(400),
            'content.scope.promise' => $text(150),
            'content.scope.cta' => $text(40),
            'content.scope.card_title' => $text(40),
            'content.scope.card_note' => $text(80),
            'content.scope.tasks' => $list(10),
            'content.scope.tasks.*' => ['array'],
            'content.scope.tasks.*.task' => $text(90),
            'content.scope.tasks.*.area' => $text(30),
            'content.scope.tasks.*.room' => [$draft ? 'nullable' : 'required', Rule::in(self::ROOMS)],
            'content.scope.extra_task' => $text(90),
            'content.scope.extra_label' => $text(30),

            'content.why.visible' => $visible,
            'content.why.eyebrow' => $text(40),
            'content.why.title' => $text(100),
            'content.why.cta' => $text(40),
            'content.why.image' => $image,
            'content.why.reasons' => $list(6),
            'content.why.reasons.*' => ['array'],
            'content.why.reasons.*.title' => $text(60),
            'content.why.reasons.*.body' => $text(300),

            'content.steps.visible' => $visible,
            'content.steps.eyebrow' => $text(40),
            'content.steps.title' => $text(100),
            'content.steps.cta' => $text(40),
            'content.steps.steps' => $list(4),
            'content.steps.steps.*' => ['array'],
            'content.steps.steps.*.title' => $text(60),
            'content.steps.steps.*.body' => $text(200),
            'content.steps.steps.*.image' => $image,

            'content.areas.visible' => $visible,
            'content.areas.eyebrow' => $text(40),
            'content.areas.title' => $text(100),
            'content.areas.paragraphs' => $list(3),
            'content.areas.paragraphs.*' => $text(400),
            'content.areas.note' => $text(200),
            'content.areas.cta' => $text(40),
            'content.areas.map_caption' => $text(120),

            'content.quote.visible' => $visible,
            'content.quote.eyebrow' => $text(40),
            'content.quote.title' => $text(100),
            'content.quote.intro' => $text(400),
            'content.quote.next_steps' => $list(4),
            'content.quote.next_steps.*' => $text(120),
            'content.quote.privacy_note' => $text(150),
            'content.quote.success_title' => $text(100),
            'content.quote.success_body' => $text(300),

            'content.faqs.visible' => $visible,
            'content.faqs.eyebrow' => $text(40),
            'content.faqs.title' => $text(100),
            'content.faqs.intro' => $text(250),
            'content.faqs.link' => $text(60),

            'content.blog.visible' => $visible,
            'content.blog.eyebrow' => $text(40),
            'content.blog.title' => $text(100),
            'content.blog.cta' => $text(40),

            'content.final_cta.visible' => $visible,
            'content.final_cta.kicker' => $text(80),
            'content.final_cta.title' => $text(100),
            'content.final_cta.body' => $text(400),
            'content.final_cta.primary_cta' => $text(40),
            'content.final_cta.secondary_cta' => $text(40),
            'content.final_cta.items' => $list(6),
            'content.final_cta.items.*' => $text(40),
            'content.final_cta.image' => $image,
        ];
    }

    /** Tasks saved before rooms existed (or with an unknown one) get a best guess. */
    protected static function afterHydrate(array $content): array
    {
        $content['scope']['tasks'] = array_map(fn (array $task) => [
            ...$task,
            'room' => in_array($task['room'], self::ROOMS, true) ? $task['room'] : self::guessRoom("{$task['task']} {$task['area']}"),
        ], $content['scope']['tasks']);

        return $content;
    }

    public static function guessRoom(string $text): string
    {
        $text = strtolower($text);

        return match (true) {
            str_contains($text, 'kitchen') || str_contains($text, 'oven') || str_contains($text, 'fridge') => 'kitchen',
            str_contains($text, 'bath') || str_contains($text, 'shower') || str_contains($text, 'toilet') => 'bathroom',
            str_contains($text, 'bed') || str_contains($text, 'living') || str_contains($text, 'lounge') => 'living',
            str_contains($text, 'floor') || str_contains($text, 'carpet') || str_contains($text, 'vacuum') || str_contains($text, 'mop') => 'floors',
            default => 'whole',
        };
    }
}
