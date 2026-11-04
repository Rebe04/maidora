<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Category;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class CategoryController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('admin/blog/categories', [
            'categories' => Category::ordered()->withCount('posts')->get()->map(fn (Category $category) => [
                'id' => $category->id,
                'name' => $category->name,
                'slug' => $category->slug,
                'description' => $category->description,
                'path' => $category->path(),
                'posts_count' => $category->posts_count,
            ]),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        Category::create([...$this->validated($request, null), 'sort_order' => (Category::max('sort_order') ?? -1) + 1]);

        return back()->with('success', 'Category added.');
    }

    public function update(Request $request, Category $category): RedirectResponse
    {
        $category->update($this->validated($request, $category));

        return back()->with('success', 'Category saved.');
    }

    /** Its posts stay, without a category. */
    public function destroy(Category $category): RedirectResponse
    {
        $category->delete();

        return back()->with('success', 'Category deleted.');
    }

    /** @return array{name: string, slug: string, description: ?string} */
    private function validated(Request $request, ?Category $category): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:60'],
            'slug' => ['required', 'string', 'max:80', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/', Rule::unique('categories', 'slug')->ignore($category)],
            'description' => ['nullable', 'string', 'max:300'],
        ], [
            'slug.regex' => 'Use lowercase letters, numbers and dashes only.',
            'slug.unique' => 'Another category already uses this address.',
        ]);
    }
}
