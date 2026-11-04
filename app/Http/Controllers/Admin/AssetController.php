<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UpdateAssetRequest;
use App\Models\Asset;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class AssetController extends Controller
{
    /**
     * Shared by uploads and replacements. 10 MB matches media-library's default
     * `max_file_size`; the pixel cap keeps conversions within memory.
     */
    private const FILE_RULES = ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:10240', 'dimensions:min_width=800,max_width=8000,max_height=8000'];

    private const FILE_MESSAGES = [
        'dimensions' => 'Images must be at least 800 pixels wide and at most 8000 pixels on each side.',
        'max' => 'Images must be smaller than 10 MB.',
    ];

    public function index(Request $request): Response
    {
        return Inertia::render('admin/media/index', [
            'assets' => $this->query($request)->paginate(48)->withQueryString()->through(fn (Asset $asset) => $asset->toLibraryItem()),
            'filters' => ['search' => (string) $request->query('search', '')],
        ]);
    }

    /** JSON listing for the media picker dialog. */
    public function picker(Request $request): JsonResponse
    {
        $page = $this->query($request)->paginate(24)->withQueryString();

        return response()->json([
            'data' => $page->getCollection()->map(fn (Asset $asset) => $asset->toLibraryItem())->all(),
            'next_page_url' => $page->nextPageUrl(),
        ]);
    }

    public function store(Request $request): RedirectResponse|JsonResponse
    {
        $request->validate(
            ['files' => ['required', 'array', 'max:20'], 'files.*' => self::FILE_RULES],
            ['files.*.dimensions' => self::FILE_MESSAGES['dimensions'], 'files.*.max' => self::FILE_MESSAGES['max']],
        );

        $assets = collect($request->file('files'))->map(fn ($file) => Asset::fromUpload($file, $request->user()));

        if ($request->wantsJson()) {
            return response()->json(['data' => $assets->map(fn (Asset $asset) => $asset->toLibraryItem())->all()]);
        }

        return back()->with('success', trans_choice('{1} Uploaded 1 image.|[2,*] Uploaded :count images.', $assets->count()));
    }

    public function update(UpdateAssetRequest $request, Asset $asset): RedirectResponse
    {
        $asset->update($request->validated());

        return back()->with('success', 'Image details saved.');
    }

    public function replace(Request $request, Asset $asset): RedirectResponse
    {
        $request->validate(['file' => self::FILE_RULES], ['file.dimensions' => self::FILE_MESSAGES['dimensions'], 'file.max' => self::FILE_MESSAGES['max']]);

        $asset->replaceFile($request->file('file'));

        return back()->with('success', 'Image replaced.');
    }

    public function destroy(Asset $asset): RedirectResponse
    {
        $usages = $asset->usages();

        if ($usages !== []) {
            return back()->with('error', 'This image is still used by: '.implode(', ', array_column($usages, 'label')).'.');
        }

        $asset->delete();

        return back()->with('success', 'Image deleted.');
    }

    /** @return Builder<Asset> */
    private function query(Request $request): Builder
    {
        $search = trim((string) $request->query('search', ''));

        return Asset::query()
            ->with('media')
            ->withCount(Asset::USAGE_COUNTS)
            ->when($search !== '', fn (Builder $query) => $query->where(fn (Builder $query) => $query
                ->where('title', 'like', "%{$search}%")
                ->orWhere('alt', 'like', "%{$search}%")))
            ->latest('id');
    }
}
