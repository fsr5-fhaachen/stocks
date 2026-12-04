<?php

namespace Modules\Catalog\Tests;

use App\Models\Category;
use App\Models\ItemPhoto;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\URL;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * What guests see in the catalog: released items per portal, kinds, free quantities and the bars.
 */
class CatalogTest extends CatalogTestCase
{
    public function test_each_portal_shows_its_released_items_only(): void
    {
        $this->released(['name' => 'Beamer']);
        $this->released(['name' => 'Nebelmaschine'], public: false, councils: true);
        $this->item(['name' => 'Geheim']);
        $this->released(['name' => 'Kaputt', 'condition_id' => $this->conditionId('defekt')]);
        $this->released(['name' => 'Ausgemustert', 'retired_at' => now()]);

        $this->get('/verleih')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Catalog::Index', false)
            ->has('entries', 1)
            ->where('entries.0.name', 'Beamer'));

        $this->unlockCouncils();
        $this->get('/verleih/fsr')->assertInertia(fn (Assert $page) => $page
            ->has('entries', 2));
    }

    public function test_equal_pieces_are_one_entry_with_how_many_are_free(): void
    {
        $category = Category::create(['name' => 'Möbel']);
        $tables = collect(range(1, 3))->map(fn () => $this->released(['name' => 'Stehtisch', 'category_id' => $category->id]));
        $this->confirmed([$tables[0]], now()->addDays(2)->setTime(10, 0), now()->addDays(3)->setTime(10, 0));

        $from = now()->addDays(2)->setTime(12, 0)->toIso8601String();
        $to = now()->addDays(2)->setTime(18, 0)->toIso8601String();
        $this->get('/verleih?'.http_build_query(compact('from', 'to')))->assertInertia(fn (Assert $page) => $page
            ->has('entries', 1)
            ->where('entries.0.kind', 'single')
            ->where('entries.0.total', 3)
            ->where('entries.0.free', 2)
            ->where('entries.0.category', 'Möbel')
            // guests get no numbers, places or loans
            ->has('entries.0', fn (Assert $entry) => $entry->hasAll(['id', 'name', 'kind', 'category', 'category_id', 'description', 'unit', 'total', 'photo', 'free'])));
    }

    public function test_the_page_of_an_entry_shows_nested_box_contents_when_public(): void
    {
        $box = $this->released(['name' => 'Partybox', 'is_container' => true, 'public_contents' => true]);
        $inner = $this->item(['name' => 'Kabelkiste', 'is_container' => true, 'container_id' => $box->id, 'location_id' => null]);
        $this->item(['name' => 'XLR-Kabel', 'container_id' => $inner->id, 'location_id' => null]);

        $this->get("/verleih/g/{$box->id}")->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Catalog::Item', false)
            ->where('entry.kind', 'box')
            ->where('entry.contents.0.name', 'Kabelkiste')
            ->where('entry.contents.0.contents.0.name', 'XLR-Kabel'));

        $box->update(['public_contents' => false]);
        $this->get("/verleih/g/{$box->id}")->assertInertia(fn (Assert $page) => $page->where('entry.contents', null));

        // an item inside a box is no entry of its own unless it is released itself
        $this->get("/verleih/g/{$inner->id}")->assertNotFound();
    }

    public function test_the_bars_show_times_and_quantities_only(): void
    {
        $item = $this->released(['name' => 'Beamer']);
        $loan = $this->confirmed([$item], now()->addDays(2)->setTime(10, 0), now()->addDays(3)->setTime(10, 0));

        $response = $this->getJson('/verleih/frei?'.http_build_query([
            'entry' => $item->id,
            'from' => now()->startOfDay()->toIso8601String(),
            'to' => now()->addWeek()->toIso8601String(),
        ]))->assertOk()->assertJsonPath('total', 1)->assertJsonPath('bars.0.taken', 1);

        $this->assertSame(['from', 'to', 'taken', 'total'], array_keys($response->json('bars.0')));
        $this->assertStringNotContainsString($loan->number, $response->getContent());
        $this->assertStringNotContainsString('Erika', $response->getContent());
    }

    public function test_photos_need_a_signed_link_of_a_released_item(): void
    {
        $item = $this->released(['name' => 'Beamer']);
        ItemPhoto::uploadAll($item, [UploadedFile::fake()->image('beamer.jpg')]);
        $photo = $item->photos()->first();

        $this->get("/verleih-fotos/{$photo->id}")->assertForbidden();
        $this->get(URL::temporarySignedRoute('catalog.photo', now()->addHour(), [$photo], absolute: false))->assertOk();

        $item->update(['catalog_public' => false]);
        $this->get(URL::temporarySignedRoute('catalog.photo', now()->addHour(), [$photo], absolute: false))->assertNotFound();
    }
}
