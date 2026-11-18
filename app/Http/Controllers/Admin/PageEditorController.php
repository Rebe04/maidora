<?php

namespace App\Http\Controllers\Admin;

use App\Content\PageRepository;
use App\Content\PageSchema;
use App\Content\PageSchemas;
use App\Content\PublicPages;
use App\Http\Controllers\Controller;
use App\Models\Page;
use App\Models\PageRevision;
use App\Rules\AssetHasAltText;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/** Pages: one structured editor (draft, publish, history, SEO, live preview) for every registered page. */
class PageEditorController extends Controller
{
    public function index(): Response
    {
        $pages = Page::query()->with('editor:id,name')->whereIn('key', PageSchemas::keys())->get()->keyBy('key');

        return Inertia::render('admin/pages/index', [
            'pages' => array_map(function (string $schema) use ($pages) {
                $page = $pages->get($schema::KEY);

                return [
                    'key' => $schema::KEY,
                    'title' => $schema::TITLE,
                    'path' => $schema::PATH,
                    'hasDraft' => $page?->draft_content !== null,
                    'publishedAt' => $page?->published_at?->toIso8601String(),
                    'updatedAt' => $page?->updated_at?->toIso8601String(),
                    'updatedBy' => $page?->editor?->name,
                    'pending' => $schema::PENDING,
                    'canHide' => $schema::CAN_HIDE,
                    'hidden' => $schema::CAN_HIDE && (bool) $page?->is_hidden,
                ];
            }, PageSchemas::all()),
        ]);
    }

    public function edit(PageRepository $pages, string $key): Response
    {
        $schema = PageSchemas::for($key);
        $page = Page::forKey($key)->load(['editor:id,name', 'ogImage.media']);
        $content = $schema::hydrate($page->draft_content ?? $page->content);

        return Inertia::render('admin/pages/edit', [
            'pageKey' => $key,
            'title' => $schema::TITLE,
            'path' => $schema::PATH,
            'pending' => $schema::PENDING,
            'page' => [
                'content' => $content,
                'images' => $pages->imagesFor(PageSchema::assetIds($content)),
                'hasDraft' => $page->draft_content !== null,
                'publishedAt' => $page->published_at?->toIso8601String(),
                'updatedAt' => $page->updated_at?->toIso8601String(),
                'updatedBy' => $page->editor?->name,
            ],
            // Closures, so the editor's autosave (a partial reload of `page`) skips them.
            'seo' => fn () => [
                'title' => $page->seo_title,
                'description' => $page->meta_description,
                'image' => $page->ogImage?->toImage(),
            ],
            'seoDefaults' => $schema::SEO_DEFAULTS,
            'revisions' => fn () => $page->revisions()->with('user:id,name')->latest('id')->take(20)->get()
                ->map(fn (PageRevision $revision) => [
                    'id' => $revision->id,
                    'createdAt' => $revision->created_at?->toIso8601String(),
                    'user' => $revision->user?->name,
                ]),
            'hideable' => $schema::HIDEABLE,
            'canHide' => $schema::CAN_HIDE,
            'hidden' => $schema::CAN_HIDE && $page->is_hidden,
            'previewUrl' => route('admin.pages.preview', $key),
        ]);
    }

    public function saveDraft(Request $request, string $key): RedirectResponse
    {
        $schema = PageSchemas::for($key);
        $data = $request->validate(['content' => ['required', 'array'], ...$schema::rules(draft: true)]);
        Page::forKey($key)->saveDraft($schema::hydrate($data['content']), $request->user());

        return back();
    }

    public function publish(Request $request, string $key): RedirectResponse
    {
        $schema = PageSchemas::for($key);
        $data = $request->validate(['content' => ['required', 'array'], ...$schema::rules()]);
        $page = Page::forKey($key);
        DB::transaction(function () use ($page, $schema, $data, $request) {
            $page->saveDraft($schema::hydrate($data['content']), $request->user());
            $page->publish($request->user());
        });

        return back()->with('success', $schema::TITLE.' page published.');
    }

    public function discard(string $key): RedirectResponse
    {
        Page::forKey($key)->discardDraft();

        return back()->with('success', 'Draft discarded.');
    }

    public function restore(Request $request, string $key, PageRevision $revision): RedirectResponse
    {
        $page = Page::forKey($key);
        abort_unless((int) $revision->page_id === (int) $page->id, 404);
        $page->restore($revision, $request->user());

        return back()->with('success', 'Revision loaded into your draft. Publish to make it live.');
    }

    public function updateSeo(Request $request, string $key): RedirectResponse
    {
        $data = $request->validate([
            'seo_title' => ['nullable', 'string', 'max:70'],
            'meta_description' => ['nullable', 'string', 'max:170'],
            'og_image_id' => ['nullable', 'integer', 'exists:assets,id', new AssetHasAltText],
        ]);
        Page::forKey($key)->update($data);

        return back()->with('success', 'Search & sharing details saved.');
    }

    /** Takes a whole page off the website, or puts it back (its content is kept either way). */
    public function updateVisibility(Request $request, string $key): RedirectResponse
    {
        $schema = PageSchemas::for($key);
        abort_unless($schema::CAN_HIDE, 404);
        $data = $request->validate(['hidden' => ['required', 'boolean']]);
        Page::forKey($key)->update(['is_hidden' => $data['hidden'], 'updated_by' => $request->user()->id]);

        return back()->with('success', $data['hidden'] ? $schema::TITLE.' page hidden from the website.' : $schema::TITLE.' page is back on the website.');
    }

    /** The public page rendered with the draft; the editor streams unsaved edits in via postMessage. */
    public function preview(PageRepository $pages, PublicPages $public, string $key): Response
    {
        $seo = $pages->seo($key);
        $content = $pages->draft($key);

        return Inertia::render($public->component($key), [
            ...$public->props($key),
            'content' => $content,
            'images' => $pages->imagesFor(PageSchema::assetIds($content)),
            'seo' => $seo,
            'preview' => true,
        ])->withViewData(['meta' => ['title' => 'Preview · '.$seo['title'], 'description' => $seo['description'], 'noindex' => true]]);
    }
}
