<?php

namespace Modules\Catalog\Tests;

use App\Models\Item;
use App\Support\Demo\DemoGenerator;
use App\Support\Settings;
use Modules\Catalog\Models\CatalogRequest;

/**
 * Release of items in the catalog: item form, several at once from the list, filter of the list,
 * and the demo data of the public page.
 */
class ReleaseTest extends CatalogTestCase
{
    public function test_the_item_form_saves_the_release_while_the_module_is_on(): void
    {
        $item = $this->item(['name' => 'Beamer']);
        $admin = $this->admin();

        $this->actingAs($admin)->put("/inventory/items/{$item->id}", ['name' => 'Beamer', 'kind' => 'single', 'catalog_public' => true, 'catalog_councils' => true])->assertSessionHasNoErrors();
        $this->assertTrue($item->refresh()->catalog_public);
        $this->assertTrue($item->catalog_councils);

        $this->deactivateModule('catalog');
        $this->actingAs($admin)->put("/inventory/items/{$item->id}", ['name' => 'Beamer', 'kind' => 'single', 'catalog_public' => false])->assertSessionHasNoErrors();
        $this->assertTrue($item->refresh()->catalog_public);
    }

    public function test_several_items_are_released_at_once_with_the_edit_permission(): void
    {
        $items = collect(range(1, 3))->map(fn () => $this->item());
        $ids = $items->pluck('id')->all();

        $this->actingAs($this->userWithPermissions('inventory.view'))->put('/catalog/release', ['ids' => $ids, 'catalog_public' => true, 'catalog_councils' => false])->assertForbidden();
        $this->actingAs($this->admin())->put('/catalog/release', ['ids' => $ids, 'catalog_public' => true, 'catalog_councils' => false])->assertSessionHasNoErrors();

        $this->assertSame(3, Item::whereIn('id', $ids)->where('catalog_public', true)->where('catalog_councils', false)->count());
    }

    public function test_the_buttons_on_the_item_page_switch_one_portal_and_keep_the_other(): void
    {
        $item = $this->item(['name' => 'Beamer']);
        $item->forceFill(['catalog_councils' => true])->save();

        $this->actingAs($this->admin())->from("/inventory/items/{$item->id}")
            ->put('/catalog/release', ['ids' => [$item->id], 'catalog_public' => true, 'catalog_councils' => true])
            ->assertRedirect("/inventory/items/{$item->id}")
            ->assertSessionHas('success', 'Die Freigabe wurde gespeichert.');

        $this->assertTrue($item->refresh()->catalog_public);
        $this->assertTrue($item->catalog_councils);
    }

    public function test_the_item_list_filters_by_release(): void
    {
        $this->released(['name' => 'Öffentlich']);
        $this->released(['name' => 'Nur FSR'], public: false, councils: true);
        $this->item(['name' => 'Intern']);

        $this->actingAs($this->admin())->get('/inventory/items?grouped=0&catalog=councils')->assertOk()->assertInertia(fn ($page) => $page
            ->where('items.data.0.name', 'Nur FSR')
            ->has('items.data', 1));
    }

    public function test_the_demo_has_both_portals_released_items_and_requests_in_every_status(): void
    {
        app(DemoGenerator::class)->run();

        $this->assertTrue((bool) app(Settings::class)->get('catalog.councils_enabled'));
        $this->assertGreaterThan(50, Item::where('catalog_public', true)->count());
        $this->assertTrue(Item::where('catalog_public', false)->where('catalog_councils', true)->exists());
        $this->assertSame(10, Item::where('name', 'Stehtisch')->count());
        foreach (['unconfirmed', 'open', 'accepted', 'declined'] as $status) {
            $this->assertTrue(CatalogRequest::where('status', $status)->exists(), "Status {$status} fehlt.");
        }
        $this->assertTrue(CatalogRequest::whereNotNull('loan_id')->exists());
    }
}
