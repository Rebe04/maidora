<?php

namespace Tests\Feature\Admin;

use App\Models\Faq;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class FaqAdminTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seedContent = true;

    public function test_index_lists_faqs_with_the_services_that_use_them(): void
    {
        $this->actingAs($this->editor())->get('/admin/faqs')->assertInertia(fn (Assert $page) => $page
            ->component('admin/faqs/index')
            ->has('faqs', 9)
            ->where('faqs.0.question', 'How much does house cleaning cost in Adelaide?')
            ->where('faqs.0.services', ['Once-Off House Cleaning', 'Event Cleaning']));
    }

    public function test_staff_can_add_and_edit_faqs(): void
    {
        $editor = $this->editor();

        $this->actingAs($editor)->post('/admin/faqs', [
            'question' => 'Do you bring your own supplies?', 'answer' => 'Yes, we bring everything needed.',
            'is_published' => true, 'show_on_home' => true,
        ])->assertSessionHasNoErrors();

        $faq = Faq::firstWhere('question', 'Do you bring your own supplies?');
        $this->assertSame(9, $faq->sort_order);
        $this->get('/')->assertInertia(fn (Assert $page) => $page->has('faqs', 10));

        $this->actingAs($editor)->put("/admin/faqs/{$faq->id}", [
            'question' => 'Do you bring your own supplies?', 'answer' => 'Yes.', 'is_published' => true, 'show_on_home' => false,
        ])->assertSessionHasNoErrors();
        $this->get('/')->assertInertia(fn (Assert $page) => $page->has('faqs', 9));
    }

    public function test_faqs_are_validated(): void
    {
        $this->actingAs($this->editor())->post('/admin/faqs', ['question' => '', 'answer' => str_repeat('a', 1501)])
            ->assertSessionHasErrors(['question', 'answer', 'is_published', 'show_on_home']);
    }

    public function test_faqs_can_be_reordered(): void
    {
        $ids = Faq::ordered()->pluck('id')->reverse()->values()->all();

        $this->actingAs($this->editor())->put('/admin/faqs/order', ['ids' => $ids])->assertSessionHasNoErrors();

        $this->get('/')->assertInertia(fn (Assert $page) => $page->where('faqs.0.question', 'Which Adelaide suburbs do you service?'));
    }

    public function test_unpublished_faqs_leave_service_pages(): void
    {
        Faq::firstWhere('question', 'Can Maidora clean before or after an event?')->update(['is_published' => false]);

        $this->get('/event-cleaning-adelaide')->assertInertia(fn (Assert $page) => $page->has('faqs', 2));
    }

    public function test_only_the_owner_can_delete(): void
    {
        $faq = Faq::first();

        $this->actingAs($this->editor())->delete("/admin/faqs/{$faq->id}")->assertForbidden();
        $this->actingAs($this->owner())->delete("/admin/faqs/{$faq->id}")->assertSessionHas('success');
        $this->assertModelMissing($faq);
        $this->assertDatabaseMissing('faq_service', ['faq_id' => $faq->id]);
    }

    public function test_deleting_a_faq_updates_service_pages(): void
    {
        $this->get('/event-cleaning-adelaide');
        $faq = Faq::firstWhere('question', 'Can Maidora clean before or after an event?');

        $this->actingAs($this->owner())->delete("/admin/faqs/{$faq->id}");

        $this->get('/event-cleaning-adelaide')->assertInertia(fn (Assert $page) => $page->has('faqs', 2));
    }
}
