<?php

namespace App\Http\Controllers;

use App\Content\AboutPage;
use App\Content\BlogPage;
use App\Content\BlogRepository;
use App\Content\BookPage;
use App\Content\CareersPage;
use App\Content\ContactPage;
use App\Content\HomePage;
use App\Content\PageRepository;
use App\Content\PricesPage;
use App\Content\PrivacyPage;
use App\Content\PublicPages;
use App\Content\ServiceRepository;
use App\Content\ServicesPage;
use App\Models\Category;
use App\Models\Post;
use App\Models\Redirect;
use App\Support\StructuredData;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

class PageController extends Controller
{
    public function __construct(
        private readonly ServiceRepository $services,
        private readonly PageRepository $pages,
        private readonly PublicPages $public,
        private readonly BlogRepository $blog,
    ) {}

    public function home(): Response
    {
        $props = $this->public->props(HomePage::KEY);

        return $this->page(HomePage::KEY, $props, [StructuredData::faqs($props['faqs'])]);
    }

    public function services(): Response
    {
        $this->abortIfHidden(ServicesPage::KEY);

        return $this->page(ServicesPage::KEY, $this->public->props(ServicesPage::KEY));
    }

    public function prices(): Response
    {
        $this->abortIfHidden(PricesPage::KEY);
        $props = $this->public->props(PricesPage::KEY);

        return $this->page(PricesPage::KEY, $props, [StructuredData::faqs($props['faqs'])]);
    }

    public function about(): Response
    {
        $this->abortIfHidden(AboutPage::KEY);

        return $this->page(AboutPage::KEY, $this->public->props(AboutPage::KEY));
    }

    public function careers(): Response
    {
        $this->abortIfHidden(CareersPage::KEY);

        return $this->page(CareersPage::KEY, $this->public->props(CareersPage::KEY));
    }

    public function contact(): Response
    {
        $this->abortIfHidden(ContactPage::KEY);

        return $this->page(ContactPage::KEY, $this->public->props(ContactPage::KEY));
    }

    /** Book online (only routed while online booking is switched on). */
    public function book(): Response
    {
        return $this->page(BookPage::KEY, $this->public->props(BookPage::KEY));
    }

    public function blog(Request $request): Response
    {
        $this->abortIfHidden(BlogPage::KEY);
        $page = $this->pageNumber($request);
        $props = $this->public->blogIndexPage(null, $page);
        abort_if($page > $props['pagination']['last'], 404);

        return $this->page(BlogPage::KEY, $props, [], ['feed' => true]);
    }

    public function blogCategory(Request $request, string $slug): Response|HttpResponse
    {
        $this->abortIfHidden(BlogPage::KEY);
        $category = Category::query()->firstWhere('slug', $slug);

        if ($category === null) {
            return $this->redirectOr404(Category::pathFor($slug));
        }

        $page = $this->pageNumber($request);
        $props = $this->public->blogIndexPage($category, $page);
        abort_if($page > $props['pagination']['last'], 404);

        return $this->page(BlogPage::KEY, $props, [StructuredData::breadcrumbs(['Home' => '/', 'Blog' => '/blog', $category->name => $category->path()])], [
            'title' => "{$category->name} | Maidora Blog",
            'description' => $category->description ?: "Articles about {$category->name} from Maidora Cleaning Services in Adelaide.",
            'feed' => true,
        ]);
    }

    public function blogPost(string $slug): Response|HttpResponse
    {
        $this->abortIfHidden(BlogPage::KEY);

        // The live post wins; only a missing one falls back to an old address's redirect.
        $post = $this->blog->find($slug);

        if ($post === null) {
            return $this->redirectOr404(Post::pathFor($slug));
        }

        $data = $post->toPublicArray();
        $props = $this->public->blogPost($data, $this->blog->related($post));
        $trail = ['Home' => '/', 'Blog' => '/blog', ...($post->category ? [$post->category->name => $post->category->path()] : []), $post->title => $post->path()];

        return Inertia::render('blog/post', $props)->withViewData([
            'meta' => [
                'title' => $data['seoTitle'],
                'description' => $data['metaDescription'],
                'image' => $this->absoluteUrl($data['cover']['url'] ?? null),
                'type' => 'article',
                'published' => $data['publishedAt'],
                'feed' => true,
                'schema' => [StructuredData::business($props['services']), StructuredData::article($data), StructuredData::breadcrumbs($trail)],
            ],
        ]);
    }

    /** A page the owner has taken off the website answers 404, as if it never existed. */
    private function abortIfHidden(string $key): void
    {
        abort_if($this->pages->isHidden($key), 404);
    }

    public function privacy(): Response
    {
        return $this->page(PrivacyPage::KEY, $this->public->props(PrivacyPage::KEY));
    }

    /**
     * Renders an editable page with its published content, images and SEO.
     *
     * @param  array<string, mixed>  $props  From `PublicPages::props()`.
     * @param  list<array<string, mixed>|null>  $schema  Page-specific structured data, beside the business schema.
     * @param  array<string, mixed>  $meta  Overrides: `title`/`description` (e.g. a blog category), `feed`…
     */
    private function page(string $key, array $props, array $schema = [], array $meta = []): Response
    {
        $seo = [...$this->pages->seo($key), ...array_intersect_key($meta, ['title' => true, 'description' => true])];

        return Inertia::render($this->public->component($key), [
            ...$props,
            'content' => $this->pages->content($key),
            'images' => $this->pages->images($key),
            'seo' => $seo,
        ])->withViewData([
            'meta' => [
                'title' => $seo['title'],
                'description' => $seo['description'],
                'image' => $this->absoluteUrl($seo['image']['url'] ?? null),
                'schema' => array_values(array_filter([StructuredData::business($props['services']), ...$schema])),
                ...array_diff_key($meta, ['title' => true, 'description' => true]),
            ],
        ]);
    }

    /** `?page=` as a positive number (anything else is the first page). */
    private function pageNumber(Request $request): int
    {
        return max(1, (int) $request->query('page', '1'));
    }

    /** An old address of a renamed page goes to its new one; anything else is a 404. */
    private function redirectOr404(string $path): HttpResponse
    {
        $redirect = Redirect::query()->firstWhere('from_path', $path);
        abort_if($redirect === null, 404);

        return redirect($redirect->to_path, $redirect->status_code);
    }

    /** Social networks need absolute og:image URLs, whatever the media disk returns. */
    private function absoluteUrl(?string $url): ?string
    {
        return $url === null || $url === '' || str_starts_with($url, 'http') ? ($url ?: null) : url($url);
    }

    /** Catch-all for top-level slugs: a published service, an old URL that moved, or 404. */
    public function service(string $slug): Response|HttpResponse
    {
        $service = $this->services->find($slug);

        if ($service === null) {
            $redirect = Redirect::query()->firstWhere('from_path', "/{$slug}");
            abort_if($redirect === null, 404);

            return redirect($redirect->to_path, $redirect->status_code);
        }

        $faqs = Arr::pull($service, 'faqs');
        $site = $this->public->site();
        $services = $site['services'];

        return Inertia::render('service', [
            ...$site,
            'blocks' => $this->pages->sharedBlocks(),
            'images' => $this->pages->homeImages(),
            'service' => $service,
            'faqs' => $faqs,
        ])->withViewData([
            'meta' => [
                'title' => $service['seoTitle'],
                'description' => $service['metaDescription'],
                'image' => $this->absoluteUrl($service['image']['url'] ?? null),
                'schema' => array_values(array_filter([StructuredData::business($services), StructuredData::faqs($faqs)])),
            ],
        ]);
    }
}
