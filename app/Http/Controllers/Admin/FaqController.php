<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\FaqRequest;
use App\Models\Faq;
use App\Models\Service;
use App\Support\ContentCache;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class FaqController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('admin/faqs/index', [
            'faqs' => Faq::ordered()->with(['services' => fn ($query) => $query->ordered()])->get()->map(fn (Faq $faq) => [
                'id' => $faq->id,
                'question' => $faq->question,
                'answer' => $faq->answer,
                'is_published' => $faq->is_published,
                'show_on_home' => $faq->show_on_home,
                'show_on_prices' => $faq->show_on_prices,
                'services' => $faq->services->map(fn (Service $service) => $service->title)->all(),
            ]),
        ]);
    }

    public function store(FaqRequest $request): RedirectResponse
    {
        Faq::create([...$request->validated(), 'sort_order' => (Faq::max('sort_order') ?? -1) + 1]);

        return back()->with('success', 'Question added.');
    }

    public function update(FaqRequest $request, Faq $faq): RedirectResponse
    {
        $faq->update($request->validated());

        return back()->with('success', 'Question saved.');
    }

    public function reorder(Request $request): RedirectResponse
    {
        $ids = $request->validate([
            'ids' => ['required', 'array'],
            'ids.*' => ['integer', 'distinct', 'exists:faqs,id'],
        ])['ids'];

        DB::transaction(function () use ($ids) {
            foreach (array_values($ids) as $index => $id) {
                Faq::whereKey($id)->update(['sort_order' => $index]);
            }
        });
        ContentCache::flush(); // mass updates fire no model events

        return back();
    }

    public function destroy(Faq $faq): RedirectResponse
    {
        $faq->delete(); // the faq_service rows cascade

        return back()->with('success', 'Question deleted.');
    }
}
