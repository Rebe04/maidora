<?php

namespace App\Http\Controllers\Admin;

use App\Content\PublicPages;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\PostRequest;
use App\Models\Asset;
use App\Models\Category;
use App\Models\Post;
use App\Support\RichText;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class PostController extends Controller
{
    public function __construct(private readonly PublicPages $public) {}

    public function index(Request $request): Response
    {
        $filters = $request->validate([
            'state' => ['nullable', Rule::in(['draft', 'scheduled', 'published'])],
            'category' => ['nullable', 'integer'],
            'search' => ['nullable', 'string', 'max:100'],
        ]);

        $posts = Post::query()
            ->with(['cover.media', 'category'])
            ->when($filters['state'] ?? null, fn (Builder $query, string $state) => match ($state) {
                'draft' => $query->drafts(),
                'scheduled' => $query->scheduled(),
                default => $query->live(),
            })
            ->when($filters['category'] ?? null, fn (Builder $query, int|string $id) => $query->where('category_id', $id))
            ->when($filters['search'] ?? null, fn (Builder $query, string $search) => $query->where('title', 'like', '%'.addcslashes($search, '%_\\').'%'))
            ->orderByDesc('updated_at')
            ->paginate(20)
            ->withQueryString()
            ->through(fn (Post $post) => [
                'id' => $post->id,
                'title' => $post->title,
                'path' => $post->path(),
                'state' => $post->state(),
                'published_at' => $post->published_at?->toIso8601String(),
                'category' => $post->category?->name,
                'thumb' => $post->cover?->getFirstMedia('file')?->getUrl('thumb'),
                'is_featured' => $post->is_featured,
                'updated_at' => $post->updated_at?->toIso8601String(),
            ]);

        return Inertia::render('admin/blog/index', [
            'posts' => $posts,
            'filters' => ['state' => $filters['state'] ?? null, 'category' => isset($filters['category']) ? (int) $filters['category'] : null, 'search' => $filters['search'] ?? ''],
            'categories' => Category::ordered()->get(['id', 'name']),
            'counts' => [
                'all' => Post::count(),
                'draft' => Post::drafts()->count(),
                'scheduled' => Post::scheduled()->count(),
                'published' => Post::live()->count(),
            ],
        ]);
    }

    public function create(): Response
    {
        return $this->form(null);
    }

    public function edit(Post $post): Response
    {
        return $this->form($post);
    }

    public function store(PostRequest $request): RedirectResponse
    {
        $post = Post::create([...$request->postData(), 'author_id' => $request->user()->id]);

        return redirect()->route('admin.blog.edit', $post)->with('success', $this->savedMessage($post));
    }

    public function update(PostRequest $request, Post $post): RedirectResponse
    {
        $data = $request->postData();
        // The form shows minutes only: an untouched date keeps its seconds (and its place in the order).
        $zone = config('app.timezone');
        if ($data['published_at'] && $post->published_at
            && $data['published_at']->format('Y-m-d H:i') === $post->published_at->timezone($zone)->format('Y-m-d H:i')) {
            $data['published_at'] = $post->published_at;
        }
        $post->update($data);

        return back()->with('success', $this->savedMessage($post));
    }

    public function destroy(Post $post): RedirectResponse
    {
        $post->delete();

        return redirect()->route('admin.blog.index')->with('success', 'Article deleted.');
    }

    /**
     * The article page for the editor's preview frame: the saved post (or an
     * empty one), which the editor then replaces live with what is typed.
     */
    public function preview(Request $request): Response
    {
        $post = $request->integer('post') ? Post::with(['cover.media', 'category', 'author', 'contentAssets.media'])->find($request->integer('post')) : null;

        return Inertia::render('blog/post', [...$this->public->blogPost($post?->toPublicArray() ?? $this->emptyPost(), []), 'preview' => true])
            ->withViewData(['meta' => ['title' => 'Preview', 'description' => '', 'noindex' => true]]);
    }

    private function savedMessage(Post $post): string
    {
        return match ($post->state()) {
            'scheduled' => 'Article scheduled for '.$post->published_at->timezone(config('app.timezone'))->format('j M Y, g:i a').'.',
            Post::PUBLISHED => 'Article published.',
            default => 'Draft saved.',
        };
    }

    private function form(?Post $post): Response
    {
        $post?->load(['cover.media', 'contentAssets.media']);

        return Inertia::render('admin/blog/edit', [
            'post' => $post ? [
                'id' => $post->id,
                'slug' => $post->slug,
                'path' => $post->path(),
                'title' => $post->title,
                'excerpt' => $post->excerpt,
                'body' => $post->body,
                'cover' => $post->cover?->toImage(),
                'category_id' => $post->category_id,
                'status' => $post->status,
                // For a datetime-local input, in the business's time zone.
                'published_at' => $post->published_at?->timezone(config('app.timezone'))->format('Y-m-d\TH:i'),
                'is_featured' => $post->is_featured,
                'seo_title' => $post->seo_title,
                'meta_description' => $post->meta_description,
                'state' => $post->state(),
                'images' => $post->contentAssets->mapWithKeys(fn (Asset $asset) => [$asset->id => $asset->toImage()]),
            ] : null,
            'categories' => Category::ordered()->get(['id', 'name', 'slug']),
            'reservedSlugs' => PostRequest::RESERVED_SLUGS,
            'bodyMax' => PostRequest::BODY_MAX,
        ]);
    }

    /** @return array<string, mixed> */
    private function emptyPost(): array
    {
        return [
            'id' => 0, 'slug' => 'preview', 'path' => '/blog/preview', 'title' => 'New article', 'excerpt' => '', 'cover' => null,
            'category' => null, 'publishedAt' => null, 'readingMinutes' => 1, 'isFeatured' => false, 'body' => RichText::empty(),
            'images' => [], 'author' => null, 'updatedAt' => null, 'seoTitle' => 'Preview', 'metaDescription' => '',
        ];
    }
}
