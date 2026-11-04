<?php

namespace App\Content;

use App\Models\Category;
use App\Models\Post;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * What the public blog shows. Not cached: a scheduled post goes live by its
 * date alone (see `Post::scopeLive()`), with nothing to flush at that moment.
 */
class BlogRepository
{
    public const PER_PAGE = 9;

    public const FEED_SIZE = 20;

    /** @return Builder<Post> */
    private function live(): Builder
    {
        return Post::live()->with(['cover.media', 'category'])->latestFirst();
    }

    /**
     * One page of the index (or a category): the featured post on the first
     * page of "all articles", then the rest, newest first.
     *
     * @return array{featured: array<string, mixed>|null, posts: list<array<string, mixed>>, pagination: array{current: int, last: int, total: int}}
     */
    public function index(?Category $category, int $page): array
    {
        // Left out of "all articles" on every page (so pages never repeat a post), shown only on the first.
        $featured = $category === null ? $this->live()->where('is_featured', true)->first() : null;
        $paginator = $this->live()
            ->when($category, fn (Builder $query) => $query->where('category_id', $category->id))
            ->when($featured, fn (Builder $query) => $query->whereKeyNot($featured->id))
            ->paginate(self::PER_PAGE, ['*'], 'page', $page);

        return [
            'featured' => $page === 1 ? $featured?->toCard() : null,
            'posts' => array_values(array_map(fn (Post $post) => $post->toCard(), $paginator->items())),
            'pagination' => ['current' => $paginator->currentPage(), 'last' => $paginator->lastPage(), 'total' => $paginator->total() + ($featured ? 1 : 0)],
        ];
    }

    /**
     * Categories with at least one live post, for the index filter.
     *
     * @return list<array{id: int, name: string, slug: string, path: string}>
     */
    public function categories(): array
    {
        return Category::query()
            ->whereHas('posts', fn (Builder $query) => $query->live())
            ->ordered()
            ->get()
            ->map(fn (Category $category) => $category->toLink())
            ->all();
    }

    /** A live post by its address, ready for the article page. */
    public function find(string $slug): ?Post
    {
        return Post::live()->with(['cover.media', 'category', 'author', 'contentAssets.media'])->where('slug', $slug)->first();
    }

    /**
     * Posts to read next: the same category first, then the newest.
     *
     * @return list<array<string, mixed>>
     */
    public function related(Post $post, int $count = 3): array
    {
        $same = $post->category_id === null ? new Collection : $this->live()
            ->where('category_id', $post->category_id)
            ->whereKeyNot($post->id)
            ->limit($count)
            ->get();
        $more = $same->count() < $count
            ? $this->live()->whereKeyNot([$post->id, ...$same->modelKeys()])->limit($count - $same->count())->get()
            : new Collection;

        return $same->concat($more)->map(fn (Post $related) => $related->toCard())->values()->all();
    }

    /** @return list<array<string, mixed>> */
    public function latest(int $count): array
    {
        return $this->live()->limit($count)->get()->map(fn (Post $post) => $post->toCard())->all();
    }

    /** @return Collection<int, Post> */
    public function feed(): Collection
    {
        return $this->live()->limit(self::FEED_SIZE)->get();
    }
}
