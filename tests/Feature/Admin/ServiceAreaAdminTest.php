<?php

namespace Tests\Feature\Admin;

use App\Models\ServiceArea;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ServiceAreaAdminTest extends TestCase
{
    use RefreshDatabase;

    public function test_index_groups_suburbs_by_region(): void
    {
        ServiceArea::factory()->create(['suburb' => 'Norwood', 'postcode' => '5067', 'region' => 'east']);
        ServiceArea::factory()->create(['suburb' => 'Glenelg', 'postcode' => '5045', 'region' => 'south', 'is_serviced' => false]);

        $this->actingAs($this->editor())->get('/admin/service-areas')->assertInertia(fn (Assert $page) => $page
            ->component('admin/service-areas/index')
            ->has('regions', 5)
            ->where('regions.1.value', 'east')
            ->where('regions.1.label', 'Eastern suburbs')
            ->where('regions.1.areas.0.suburb', 'Norwood')
            ->where('regions.2.areas.0.is_serviced', false));
    }

    public function test_staff_can_add_and_edit_suburbs(): void
    {
        $editor = $this->editor();

        $this->actingAs($editor)->post('/admin/service-areas', ['suburb' => 'Prospect', 'postcode' => '5082', 'region' => 'north', 'is_serviced' => true])
            ->assertSessionHasNoErrors();

        $area = ServiceArea::firstWhere('suburb', 'Prospect');
        $this->actingAs($editor)->put("/admin/service-areas/{$area->id}", ['suburb' => 'Prospect', 'postcode' => '5082', 'region' => 'north', 'is_serviced' => false])
            ->assertSessionHasNoErrors();

        $this->assertFalse($area->fresh()->is_serviced);
    }

    public function test_suburbs_are_validated(): void
    {
        ServiceArea::factory()->create(['suburb' => 'Unley', 'postcode' => '5061']);
        $editor = $this->editor();

        $this->actingAs($editor)->post('/admin/service-areas', ['suburb' => '', 'postcode' => '3000', 'region' => 'mars', 'is_serviced' => true])
            ->assertSessionHasErrors(['suburb', 'postcode', 'region']);
        $this->actingAs($editor)->post('/admin/service-areas', ['suburb' => 'Unley', 'postcode' => '5061', 'region' => 'south', 'is_serviced' => true])
            ->assertSessionHasErrors('suburb');
        $this->actingAs($editor)->post('/admin/service-areas', ['suburb' => ' unley ', 'postcode' => ' 5061', 'region' => 'south', 'is_serviced' => true])
            ->assertSessionHasErrors('suburb');
    }

    public function test_editing_a_suburb_may_keep_its_own_name(): void
    {
        $area = ServiceArea::factory()->create(['suburb' => 'Unley', 'postcode' => '5061', 'region' => 'south']);

        $this->actingAs($this->editor())->put("/admin/service-areas/{$area->id}", ['suburb' => 'Unley', 'postcode' => '5061', 'region' => 'central', 'is_serviced' => true])
            ->assertSessionHasNoErrors();
    }

    public function test_only_the_owner_can_delete(): void
    {
        $area = ServiceArea::factory()->create();

        $this->actingAs($this->editor())->delete("/admin/service-areas/{$area->id}")->assertForbidden();
        $this->actingAs($this->owner())->delete("/admin/service-areas/{$area->id}")->assertSessionHas('success');
        $this->assertModelMissing($area);
    }
}
