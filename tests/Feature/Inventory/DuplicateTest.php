<?php

namespace Tests\Feature\Inventory;

use App\Actions\Inventory\DuplicateItem;
use App\Actions\Inventory\StockBook;
use App\Enums\MovementType;
use App\Enums\RetireReason;
use App\Models\Item;
use App\Models\ItemComponent;
use App\Models\ItemCondition;
use App\Models\ItemStock;
use App\Models\Location;
use App\Support\Inventory\ItemNames;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * Duplicating items and boxes with their contents, numbered names (App\Actions\Inventory\DuplicateItem,
 * App\Support\Inventory\ItemNames).
 */
class DuplicateTest extends TestCase
{
    private const ALL = ['place', 'home', 'category', 'description', 'notes', 'label_hint', 'photos', 'components', 'catalog'];

    /**
     * @param  list<string>|null  $contents
     * @return array{renamed: string|null, items: list<Item>, short: list<string>, photos: list<array{0: Item, 1: Item}>}
     */
    private function duplicate(Item $item, int $copies = 1, ?array $contents = null, bool $short = false, array $take = self::ALL, bool $numberNames = true): array
    {
        return app(DuplicateItem::class)->handle($this->admin(), $item, $copies, $item->condition, array_fill_keys($take, true), $contents, $numberNames, $short);
    }

    public function test_the_original_becomes_one_and_the_copies_get_the_next_numbers(): void
    {
        $shelf = Location::factory()->create();
        $computer = Item::factory()->at($shelf)->create(['name' => 'Rechner', 'description' => 'i5, 16 GB', 'ean' => '4006381333931']);

        $result = $this->duplicate($computer, 2);

        $this->assertSame('Rechner 1', $result['renamed']);
        $this->assertSame('Rechner 1', $computer->fresh()->name);
        $this->assertSame(['Rechner 2', 'Rechner 3'], array_map(fn (Item $item) => $item->name, $result['items']));
        $copy = $result['items'][0]->fresh();
        $this->assertNotSame($computer->number, $copy->number);
        $this->assertSame($shelf->id, $copy->location_id);
        $this->assertSame('i5, 16 GB', $copy->description);
        // the EAN was not ticked
        $this->assertNull($copy->ean);
        $this->assertNull($copy->label_printed_at);
        $this->assertSame("Kopie von {$computer->number}", $copy->movements()->where('type', MovementType::Create)->value('note'));
    }

    public function test_free_numbers_fill_gaps_first_and_retired_items_free_theirs(): void
    {
        $first = Item::factory()->create(['name' => 'Rechner 1']);
        Item::factory()->create(['name' => 'Rechner 3']);
        Item::factory()->create(['name' => 'Rechner 5', 'retired_at' => now()]);
        Item::factory()->create(['name' => 'Rechnerkabel 2']);

        $names = ItemNames::forDuplicates($first, 3);

        $this->assertNull($names['original']);
        $this->assertSame(['Rechner 2', 'Rechner 4', 'Rechner 5'], $names['copies']);
        $this->assertSame(['Funkgerät'], ItemNames::forPieces('Funkgerät', 1));
        $this->assertSame(['Rechner 2', 'Rechner 4'], ItemNames::forPieces('Rechner', 2));
    }

    public function test_an_original_without_number_takes_the_smallest_free_one(): void
    {
        Item::factory()->create(['name' => 'Rechner 1']);
        $original = Item::factory()->create(['name' => 'Rechner']);

        $names = ItemNames::forDuplicates($original, 1);

        $this->assertSame('Rechner 2', $names['original']);
        $this->assertSame(['Rechner 3'], $names['copies']);
    }

    public function test_a_number_without_siblings_belongs_to_the_name(): void
    {
        $phone = Item::factory()->create(['name' => 'iPhone 12']);
        Item::factory()->create(['name' => 'iPhone']);

        $names = ItemNames::forDuplicates($phone, 2);

        $this->assertSame('iPhone 12 1', $names['original']);
        $this->assertSame(['iPhone 12 2', 'iPhone 12 3'], $names['copies']);
        $this->assertSame(['Akku 18650 1', 'Akku 18650 2'], ItemNames::forPieces('Akku 18650', 2));

        // with numbered pieces, the number counts again
        $phone->update(['name' => 'iPhone 12 1']);
        Item::factory()->create(['name' => 'iPhone 12 2']);
        $this->assertSame(['iPhone 12 3'], ItemNames::forDuplicates($phone->fresh(), 1)['copies']);
    }

    public function test_without_numbering_the_names_stay(): void
    {
        $lamp = Item::factory()->create(['name' => 'Lampe']);

        $result = $this->duplicate($lamp, 2, numberNames: false);

        $this->assertNull($result['renamed']);
        $this->assertSame(['Lampe', 'Lampe'], array_map(fn (Item $item) => $item->name, $result['items']));
    }

    public function test_components_count_as_checked_and_the_condition_history_stays_behind(): void
    {
        $case = Item::factory()->create(['name' => 'Werkzeugkoffer', 'components_checked_at' => now()->subMonth()]);
        $case->components()->create(['position' => 0, 'name' => 'Hammer', 'quantity' => 1, 'missing' => 1]);
        $case->conditionChanges()->create(['from_condition' => 'gut', 'to_condition' => 'gut', 'reason' => 'Test']);

        $copy = $this->duplicate($case)['items'][0]->fresh();

        $component = $copy->components()->first();
        $this->assertInstanceOf(ItemComponent::class, $component);
        $this->assertSame('Hammer', $component->name);
        $this->assertSame(0, $component->missing);
        $this->assertNotNull($copy->components_checked_at);
        $this->assertSame(0, $copy->conditionChanges()->count());
        $this->assertSame($case->condition_id, $copy->condition_id);
    }

    public function test_a_box_is_copied_with_its_contents_and_bulk_pieces_from_eingang(): void
    {
        $shelf = Location::factory()->create();
        $box = Item::factory()->container()->at($shelf)->create(['name' => 'Tontechnik-Kiste']);
        $inner = Item::factory()->container()->at($box)->create(['name' => 'Mikrofon-Box']);
        $microphone = Item::factory()->at($inner)->create(['name' => 'Mikrofon SM58']);
        $microphone->forceFill(['home_container_id' => $inner->id])->save();
        $mixer = Item::factory()->at($box)->create(['name' => 'Mischpult']);
        $cables = Item::factory()->bulk(10)->stockedAt()->create(['name' => 'XLR-Kabel']);
        app(StockBook::class)->transfer($this->admin(), $cables, null, $box, 4);
        app(StockBook::class)->setTarget($cables, $box, 5);

        $result = $this->duplicate($box);

        // box, inner box, microphone, mixer
        $this->assertCount(4, $result['items']);
        $copy = $result['items'][0];
        $this->assertSame('Tontechnik-Kiste 2', $copy->name);
        $this->assertSame(['Mikrofon-Box', 'Mischpult'], $copy->contents()->orderBy('name')->pluck('name')->all());
        $innerCopy = $copy->contents()->where('name', 'Mikrofon-Box')->first();
        $micCopy = $innerCopy->contents()->first();
        $this->assertSame('Mikrofon SM58', $micCopy->name);
        // a home in the original box points to the copy
        $this->assertSame($innerCopy->id, $micCopy->home_container_id);
        $stock = ItemStock::for($cables, $copy);
        $this->assertSame(4, $stock->quantity);
        $this->assertSame(5, $stock->target_quantity);
        $this->assertSame(2, ItemStock::for($cables, null)->quantity);
        $this->assertSame(10, $cables->fresh()->quantity);
    }

    public function test_contents_left_out_are_not_copied(): void
    {
        $box = Item::factory()->container()->create();
        $inner = Item::factory()->container()->at($box)->create();
        Item::factory()->at($inner)->create();
        $kept = Item::factory()->at($box)->create();

        $result = $this->duplicate($box, 1, ["item-{$kept->id}"]);

        $this->assertCount(2, $result['items']);
        $this->assertSame([$kept->name], $result['items'][0]->contents()->pluck('name')->all());
    }

    public function test_too_few_pieces_in_eingang_stop_unless_confirmed(): void
    {
        $box = Item::factory()->container()->create();
        $cables = Item::factory()->bulk(9)->stockedAt()->create(['name' => 'XLR-Kabel']);
        app(StockBook::class)->transfer($this->admin(), $cables, null, $box, 6);

        $plan = app(DuplicateItem::class)->plan($box, 1, null);
        $this->assertSame(1, $plan['items']);
        $this->assertSame(['needed' => 6, 'incoming' => 3], array_intersect_key($plan['short'][0], ['needed' => 0, 'incoming' => 0]));

        try {
            $this->duplicate($box);
            $this->fail('not enough in Eingang');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('short', $exception->errors());
        }
        $this->assertSame(2, Item::count());

        $result = $this->duplicate($box, short: true);

        $this->assertSame(['XLR-Kabel'], $result['short']);
        $stock = ItemStock::for($cables, $result['items'][0]);
        $this->assertSame(3, $stock->quantity);
        $this->assertSame(6, $stock->target_quantity);
        $this->assertTrue($stock->isShort());
    }

    public function test_bulk_items_and_retired_items_can_not_be_duplicated_and_the_limit_counts_no_bulk_items(): void
    {
        $bulk = Item::factory()->bulk()->stockedAt()->create();
        try {
            $this->duplicate($bulk);
            $this->fail('bulk item');
        } catch (ValidationException) {
        }

        $retired = Item::factory()->create(['retired_at' => now(), 'retired_reason' => RetireReason::Defective]);
        try {
            $this->duplicate($retired);
            $this->fail('retired item');
        } catch (ValidationException) {
        }

        $box = Item::factory()->container()->create();
        Item::factory()->count(4)->at($box)->create();
        // 5 items per copy, 50 copies = 250
        $this->expectException(ValidationException::class);
        $this->duplicate($box, 50);
    }

    public function test_the_routes_need_the_right_to_edit_items(): void
    {
        $item = Item::factory()->create(['name' => 'Beamer']);
        $condition = ItemCondition::where('name', 'gut')->value('id');

        $this->actingAs($this->userWithPermissions('inventory.view'))
            ->post("/inventory/items/{$item->id}/duplicate", ['copies' => 1, 'condition_id' => $condition])
            ->assertForbidden();

        $this->actingAs($this->userWithPermissions('inventory.view', 'inventory.edit'))
            ->postJson("/inventory/items/{$item->id}/duplicate/preview", ['copies' => 2, 'number_names' => true])
            ->assertOk()
            ->assertJsonPath('names.original', 'Beamer 1')
            ->assertJsonPath('names.copies', ['Beamer 2', 'Beamer 3'])
            ->assertJsonPath('items', 2);

        $this->actingAs($this->userWithPermissions('inventory.view', 'inventory.edit'))
            ->post("/inventory/items/{$item->id}/duplicate", ['copies' => 2, 'number_names' => true, 'condition_id' => $condition, 'take' => ['category']])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('created', fn (array $created) => count($created) === 2 && $created[0]['name'] === 'Beamer 2');
        $this->assertSame(3, Item::where('name', 'like', 'Beamer %')->count());
    }

    public function test_a_home_anywhere_in_the_copied_box_points_to_its_copy(): void
    {
        $box = Item::factory()->container()->create(['name' => 'Kiste']);
        $inner = Item::factory()->container()->at($box)->create(['name' => 'Fach']);
        $microphone = Item::factory()->at($inner)->create(['name' => 'Mikrofon']);
        $microphone->forceFill(['home_container_id' => $box->id])->save();
        $stand = Item::factory()->at($box)->create(['name' => 'Stativ']);
        $stand->forceFill(['home_container_id' => $inner->id])->save();

        foreach ([self::ALL, []] as $take) {
            $copy = $this->duplicate($box->fresh(), take: $take, numberNames: false)['items'][0];
            $innerCopy = $copy->contents()->where('name', 'Fach')->firstOrFail();

            $this->assertSame($copy->id, $innerCopy->contents()->where('name', 'Mikrofon')->value('home_container_id'));
            $this->assertSame($innerCopy->id, $copy->contents()->where('name', 'Stativ')->value('home_container_id'));
        }
    }

    public function test_photos_wait_for_the_commit(): void
    {
        $item = Item::factory()->create(['name' => 'Beamer']);

        $result = $this->duplicate($item);

        $this->assertSame([[$item->id, $result['items'][0]->id]], array_map(fn (array $pair) => [$pair[0]->id, $pair[1]->id], $result['photos']));
        $this->assertSame(0, app(DuplicateItem::class)->copyPhotos($result['photos']));
        $this->assertNull(DuplicateItem::photosMessage(0));
        $this->assertStringContainsString('Bei 2 Kopien', (string) DuplicateItem::photosMessage(2));
    }
}
