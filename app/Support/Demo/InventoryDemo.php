<?php

namespace App\Support\Demo;

use App\Actions\Inventory\ChangeItemCondition;
use App\Actions\Inventory\CreateItem;
use App\Actions\Inventory\DuplicateItem;
use App\Actions\Inventory\MoveItem;
use App\Actions\Inventory\RetireItem;
use App\Actions\Inventory\SaveLocation;
use App\Actions\Inventory\StockBook;
use App\Actions\Labels\ReserveNumbers;
use App\Enums\ItemKind;
use App\Enums\LocationType;
use App\Enums\RetireReason;
use App\Models\Category;
use App\Models\Item;
use App\Models\ItemCondition;
use App\Models\Location;
use App\Support\Inventory\ItemNumbers;

/**
 * Demo inventory of the core: 60 locations on all four levels, categories, 30 boxes and about 400
 * items, built from short lists of building blocks. First the required cases (every variant the
 * inventory knows), then random items until the total is reached. See documentation/DEMO.md.
 *
 * Tags for later parts: "compartment", "box" (boxes on a shelf, not on the test sheet),
 * "lendable" (single pieces at their home), "lendable_bulk" (bulk items at their home that are not
 * consumables), "consumable".
 */
class InventoryDemo implements DemoPart
{
    /**
     * Items in total, boxes included.
     */
    public const ITEMS = 400;

    /**
     * Boxes in total, without the duplicated box ("Tontechnik-Kiste 1" and "2").
     */
    public const BOXES = 30;

    /**
     * Boxes of the duplicated box: the original and its copy.
     */
    public const DUPLICATED_BOXES = 2;

    /**
     * Addresses with their rooms (code => name).
     */
    private const ROOMS = [
        'EU' => ['name' => 'Eupener Straße', 'rooms' => ['014' => 'Lager', '015' => 'Technikraum', '102' => 'FSR-Büro']],
        'BA' => ['name' => 'Bayernallee', 'rooms' => ['001' => 'Keller', '012' => 'Lager', '020' => 'Küche']],
    ];

    /**
     * Buildings of the first address (code => name, shown in the code, rooms): one in the codes,
     * one not; their rooms stay empty.
     */
    private const BUILDINGS = [
        'A' => ['name' => 'Hauptgebäude', 'show_in_code' => true, 'rooms' => ['201' => 'Seminarraum']],
        'W' => ['name' => 'Werkstatt', 'show_in_code' => false, 'rooms' => ['W01' => 'Halle']],
    ];

    /**
     * Building blocks of single pieces: category => [kinds of devices, makers].
     */
    private const SINGLES = [
        'Audio' => [['Lautsprecher', 'Aktivbox', 'Subwoofer', 'Mischpult', 'Funkmikrofon', 'Mikrofon', 'Endstufe', 'In-Ear-Sender'], ['Yamaha', 'Shure', 'Behringer', 'LD Systems', 'Sennheiser', 'JBL', 'the box']],
        'Licht' => [['LED-Scheinwerfer', 'Moving Head', 'Nebelmaschine', 'Lichtpult', 'Stroboskop', 'Lichtleiste'], ['Stairville', 'Eurolite', 'Cameo', 'Showtec']],
        'Video' => [['Beamer', 'Leinwand', 'Laptop', 'Kamera', 'Monitor', 'HDMI-Splitter'], ['Epson', 'BenQ', 'Lenovo', 'Sony', 'Dell']],
        'Möbel' => [['Stehtisch', 'Pavillon 3 × 3 m', 'Klapptisch', 'Rednerpult', 'Garderobenständer'], ['Kopp', 'Rexel', 'Bremshey']],
        'Spiele' => [['Kicker', 'Wikingerschach', 'Tischtennisplatte', 'Riesen-Jenga', 'Bierpong-Tisch'], ['Ullrich', 'Kettler', 'Spielwerk']],
        'Werkzeug' => [['Akkuschrauber', 'Werkzeugkoffer', 'Leiter', 'Kabeltrommel', 'Heißklebepistole'], ['Bosch', 'Makita', 'Krause', 'Brennenstuhl']],
    ];

    /**
     * Building blocks of bulk items: category => [names, unit, smallest and largest quantity].
     */
    private const BULKS = [
        'Kabel' => [['XLR-Kabel', 'Klinkenkabel', 'HDMI-Kabel', 'Kaltgerätekabel', 'Verlängerungskabel', 'Mehrfachsteckdose', 'DMX-Kabel'], 'Stück', 4, 30],
        'Möbel' => [['Bierzeltgarnitur', 'Stuhl', 'Bierbank'], 'Sets', 4, 40],
        'Deko' => [['Lichterkette', 'Tischdecke', 'Girlande', 'Fahne'], 'Stück', 3, 20],
        'Küche' => [['Becher', 'Teller', 'Besteck-Set', 'Schüssel', 'Thermoskanne', 'Kühlbox'], 'Stück', 5, 120],
    ];

    /**
     * Building blocks of consumables: [names, unit, smallest and largest quantity].
     */
    private const CONSUMABLES = [
        [['Gaffa-Tape', 'Panzertape', 'Malerkrepp'], 'Rollen', 3, 24],
        [['Kabelbinder', 'Batterien AA', 'Batterien AAA', 'Müllsäcke', 'Servietten'], 'Packungen', 2, 15],
    ];

    /**
     * Variants added to names: lengths of cables, sizes, numbers.
     */
    private const LENGTHS = ['1 m', '3 m', '5 m', '10 m', '20 m'];

    /**
     * Names of boxes.
     */
    private const BOX_NAMES = ['Kabelkiste', 'Technikkoffer', 'Partybox', 'Werkzeugkiste', 'Lichtkoffer', 'Mikrofonkoffer', 'Deko-Kiste', 'Küchenbox', 'Spielekiste', 'Erste-Hilfe-Box'];

    /**
     * Created categories by name.
     *
     * @var array<string, Category>
     */
    private array $categories = [];

    /**
     * Conditions by name.
     *
     * @var array<string, ItemCondition>
     */
    private array $conditions = [];

    /**
     * Compartments and shelves items are put in.
     *
     * @var list<Location>
     */
    private array $places = [];

    /**
     * Boxes items are put in.
     *
     * @var list<Item>
     */
    private array $boxes = [];

    private int $created = 0;

    /**
     * Room in the building that is in the codes ("EU-A-201"), on the test sheet as target.
     */
    private ?Location $buildingRoom = null;

    public function __construct(
        private readonly SaveLocation $saveLocation,
        private readonly CreateItem $createItem,
        private readonly MoveItem $moveItem,
        private readonly RetireItem $retireItem,
        private readonly ChangeItemCondition $changeCondition,
        private readonly ReserveNumbers $reserveNumbers,
        private readonly ItemNumbers $numbers,
        private readonly StockBook $stock,
        private readonly DuplicateItem $duplicateItem,
    ) {}

    /**
     * {@inheritDoc}
     */
    public function run(DemoContext $demo): void
    {
        $this->conditions = ItemCondition::all()->keyBy('name')->all();
        $this->createLocations($demo);
        $this->createCategories();
        $this->createBoxes($demo);
        $this->createRequiredCases($demo);
        $this->createComponentsAndCopies($demo);

        while ($this->created < self::ITEMS) {
            $this->createRandomItem($demo);
        }

        $this->markLabels($demo);
    }

    /**
     * Two addresses, six rooms, sixteen shelves and 36 compartments; in the first address also two
     * buildings with a room each (one building in the codes, one not), one shelf in the first.
     */
    private function createLocations(DemoContext $demo): void
    {
        $shelfIndex = 0;
        foreach (self::ROOMS as $addressCode => $address) {
            $addressLocation = $this->saveLocation->handle(null, ['parent_id' => null, 'code' => $addressCode, 'name' => $address['name']]);
            foreach ($address['rooms'] as $roomCode => $roomName) {
                $room = $this->saveLocation->handle(null, ['parent_id' => $addressLocation->id, 'code' => (string) $roomCode, 'name' => $roomName]);
                // 16 shelves on 6 rooms: two rooms get two, the others three
                $shelves = in_array($roomName, ['FSR-Büro', 'Küche'], true) ? 2 : 3;
                for ($number = 1; $number <= $shelves; $number++) {
                    $shelf = $this->saveLocation->handle(null, ['parent_id' => $room->id, 'code' => sprintf('R%02d', $number), 'name' => $demo->pick(['Schwerlastregal', 'Steckregal', 'Schrank', 'Gitterbox'])]);
                    $this->places[] = $shelf;
                    // 36 compartments on 16 shelves: the first four shelves get three
                    $compartments = $shelfIndex++ < 4 ? 3 : 2;
                    for ($level = 1; $level <= $compartments; $level++) {
                        $compartment = $this->saveLocation->handle(null, ['parent_id' => $shelf->id, 'code' => (string) $level]);
                        $this->places[] = $compartment;
                        $demo->tag('compartment', $compartment);
                    }
                }
            }
        }

        $address = Location::where('code', array_key_first(self::ROOMS))->whereNull('parent_id')->firstOrFail();
        foreach (self::BUILDINGS as $code => $building) {
            $parent = $this->saveLocation->handle(null, ['parent_id' => $address->id, 'type' => 'building', 'code' => $code, 'name' => $building['name'], 'show_in_code' => $building['show_in_code']]);
            foreach ($building['rooms'] as $roomCode => $roomName) {
                $room = $this->saveLocation->handle(null, ['parent_id' => $parent->id, 'code' => (string) $roomCode, 'name' => $roomName]);
                if ($building['show_in_code']) {
                    $this->saveLocation->handle(null, ['parent_id' => $room->id, 'code' => 'R01', 'name' => 'Steckregal']);
                    $this->buildingRoom = $room;
                }
            }
        }
    }

    /**
     * Categories with sub categories.
     */
    private function createCategories(): void
    {
        foreach (['Technik' => ['Audio', 'Licht', 'Video', 'Kabel'], 'Party' => ['Möbel', 'Deko', 'Küche'], 'Freizeit' => ['Spiele'], 'Material' => ['Werkzeug', 'Verbrauch']] as $parent => $children) {
            $parentCategory = Category::create(['name' => $parent]);
            $this->categories[$parent] = $parentCategory;
            foreach ($children as $child) {
                $this->categories[$child] = Category::create(['name' => $child, 'parent_id' => $parentCategory->id]);
            }
        }
        $this->categories['Boxen'] = Category::create(['name' => 'Boxen']);
    }

    /**
     * 30 boxes in compartments; the last three lie in other boxes (box in box).
     */
    private function createBoxes(DemoContext $demo): void
    {
        for ($index = 0; $index < self::BOXES; $index++) {
            $name = self::BOX_NAMES[$index % count(self::BOX_NAMES)].' '.(intdiv($index, count(self::BOX_NAMES)) + 1);
            $inner = $index >= self::BOXES - 3;
            $place = $inner ? $this->boxes[$index - 20] : $demo->pick($this->places);
            $box = $this->create($demo, ['name' => $name, 'kind' => 'single', 'is_container' => true, 'category_id' => $this->categories['Boxen']->id], 'gut', $place);
            $this->boxes[] = $box;
            // the first two boxes are on the test sheet as they are, later parts do not lend them
            $demo->tag($inner ? 'inner_box' : ($index < 2 ? 'sheet_box' : 'box'), $box);
        }
    }

    /**
     * Every variant of the inventory at least twice, the first one of each on the test sheet.
     */
    private function createRequiredCases(DemoContext $demo): void
    {
        [$first, $second] = $demo->tagged('compartment');
        $demo->label($first->full_code, $first->full_code, 'Fach', 'Öffnet das Fach mit seinen Gegenständen; im Scan-Tab „Hierher umlagern“.');
        // the target of moving is the room in the building, so its code and path are on the sheet too
        $room = $this->buildingRoom;
        $demo->label($room->full_code, $room->full_code, 'Raum im Gebäude mit Code, Ziel zum Umlagern', 'Als zweiter Scan beim Umlagern: der Gegenstand liegt danach hier. Der Pfad zeigt Adresse › Gebäude › Raum.');

        for ($round = 0; $round < 2; $round++) {
            $single = $this->createSingle($demo, 'Audio', $first);
            $bulk = $this->createBulk($demo, 'Kabel', $first);
            $consumable = $this->createConsumable($demo, $second);
            // the first consumable is below its minimum stock ("Mangel", filter "Unter Mindestbestand")
            if ($round === 0) {
                Item::whereKey($consumable->id)->toBase()->update(['min_quantity' => $consumable->quantity + 10]);
            }
            $defect = $this->createSingle($demo, 'Licht', $second);
            $this->changeCondition->handle($demo->actor, $defect, $this->conditions['defekt'], 'Lüfter läuft nicht mehr an.');
            $retired = $this->createSingle($demo, 'Video', $second);
            $this->retireItem->handle($demo->actor, $retired, RetireReason::Defective, 'Display gebrochen.');
            $hint = $this->createSingle($demo, 'Video', $first, 'gut', ['label_hint' => 'Achtung, zerbrechlich']);
            $demo->photo($hint, $hint->name);
            $demo->photo($hint, 'Zubehör');
            $this->createSingle($demo, 'Werkzeug', null);
            // a bulk item at two places: some of its pieces moved into a box
            $spread = $this->createBulk($demo, 'Möbel', $second, 20);
            $this->moveItem->handle($demo->actor, $spread, $this->boxes[0], 5, 'Für die Partybox.');
            // the box should hold 8 ("Sollmenge", 5 of 8: "Auffüllen"); new pieces wait in "Eingang"
            $this->stock->setTarget($spread, $this->boxes[0], 8);
            $this->stock->receive($demo->actor, $spread, 6, note: 'Bestellung');
            // captured without place: the pieces wait in "Eingang", the home is a suggestion
            $this->createBulk($demo, 'Kabel', null, null, 'neu', $first);

            if ($round === 0) {
                $demo->label($single->number, $single->name, 'Einzelstück', 'Karte mit Umlagern, Zustand, Etikett.');
                $demo->label($bulk->number, $bulk->name, 'Mengenartikel', 'Karte mit Menge und der Stelle, an der sie liegt.');
                $demo->label($consumable->number, $consumable->name, 'Verbrauchsmaterial', 'Karte mit Knopf „Verbraucht“.');
                $demo->label($defect->number, $defect->name, 'Defekter Gegenstand', 'Zustand rot; nicht verleihbar.');
                $demo->label($retired->number, $retired->name, 'Ausgemustert', 'Karte „ausgemustert“, keine Aktionen.');
                $demo->label($spread->number, $spread->name, 'Mengenartikel an zwei Stellen', "15 in {$second->full_code}, 5 von soll 8 in {$this->boxes[0]->number}, 6 im Eingang; Umlagern fragt „Von“, die Box bietet „Auffüllen“.");
                $demo->label($hint->number, $hint->name, 'Mit Hinweis und Fotos', 'Karte mit Foto; Etikett trägt „Achtung, zerbrechlich“.');
            }
        }

        // boxes with contents, an inner box
        $box = $this->boxes[1];
        foreach (['Audio', 'Kabel', 'Video'] as $category) {
            $category === 'Kabel' ? $this->createBulk($demo, $category, $box) : $this->createSingle($demo, $category, $box);
        }
        $innerBox = $demo->tagged('inner_box')[0];
        $this->createSingle($demo, 'Werkzeug', $innerBox);
        $demo->label($box->number, $box->name, 'Box mit Inhalt', 'Öffnet die Box; ohne Anmeldung die Inhaltsliste zum Abhaken.');
        $demo->label($innerBox->number, $innerBox->name, 'Box in einer Box', "Liegt in {$innerBox->container->number}; der Inhalt reist mit.");

        // stock labels: reserved numbers without item yet, and a number nobody has
        $reserved = $this->reserveNumbers->handle($demo->actor, 6);
        $demo->label($reserved->first()->number, 'Etikett auf Vorrat', 'Reservierte Nummer', 'Bietet „Gegenstand anlegen“ mit dieser Nummer an.');
        $digits = '99999';
        $unknown = $this->numbers->prefix().'-'.$digits.ItemNumbers::checkDigit($digits);
        $demo->label($unknown, 'Unbekannt', 'Unbekannte Nummer', 'Meldung „Zu … gibt es nichts.“');
    }

    /**
     * Components ("Bestandteile") with something missing, and a box duplicated with its contents.
     * Not on the test sheet (it has room for 24 labels), found by name.
     */
    private function createComponentsAndCopies(DemoContext $demo): void
    {
        [$first, $second] = $demo->tagged('compartment');

        // a tool case whose hammer is missing: not complete, "Prüfen" on its page
        [, $makers] = self::SINGLES['Werkzeug'];
        $case = $this->create($demo, [
            'name' => 'Werkzeugkoffer '.$demo->pick($makers),
            'kind' => 'single',
            'category_id' => $this->categories['Werkzeug']->id,
            'components' => [['name' => 'Hammer', 'quantity' => 1], ['name' => 'Schraubendreher-Set', 'quantity' => 1], ['name' => 'Zange', 'quantity' => 2]],
        ], 'gut', $first);
        $case->components()->where('name', 'Hammer')->update(['missing' => 1]);

        // sets of cutlery (unit "Sets" has components): 2 knives are missing over all sets
        $cutlery = $this->create($demo, [
            'name' => 'Besteck-Set',
            'kind' => 'bulk',
            'quantity' => 12,
            'unit' => 'Sets',
            'category_id' => $this->categories['Küche']->id,
            'components' => [['name' => 'Messer', 'quantity' => 1], ['name' => 'Gabel', 'quantity' => 1], ['name' => 'Löffel', 'quantity' => 2]],
        ], 'gut', $second);
        $cutlery->components()->where('name', 'Messer')->update(['missing' => 2]);

        // a box with sound equipment, duplicated: "Tontechnik-Kiste 1" and "Tontechnik-Kiste 2";
        // its cables come out of "Eingang" for the copy
        $box = $this->create($demo, ['name' => 'Tontechnik-Kiste', 'kind' => 'single', 'is_container' => true, 'category_id' => $this->categories['Boxen']->id], 'gut', $second);
        $this->createSingle($demo, 'Audio', $box);
        $this->createSingle($demo, 'Audio', $box);
        $cables = $this->createBulk($demo, 'Kabel', null, 12);
        $this->stock->transfer($demo->actor, $cables, null, $box, 4);
        $this->stock->setTarget($cables, $box, 4);
        $copy = $this->duplicateItem->handle($demo->actor, $box, 1, $this->conditions['gut'], array_fill_keys(DuplicateItem::TAKE, true), null, true);
        $this->duplicateItem->copyPhotos($copy['photos']);
    }

    /**
     * One random item: two of five are single pieces, two bulk items, one a consumable. A third
     * lies in a box, a few lie away from their home or have no place.
     */
    private function createRandomItem(DemoContext $demo): void
    {
        $place = $demo->chance(0.3) ? $demo->pick($this->boxes) : $demo->pick($this->places);
        $home = $place;
        if ($demo->chance(0.04)) {
            $place = $demo->pick($this->places);
        } elseif ($demo->chance(0.02)) {
            $place = null;
        }
        $condition = $demo->weighted(['neu' => 2, 'gut' => 10, 'gebraucht' => 5, 'defekt' => 1]);

        $kind = $demo->weighted(['single' => 2, 'bulk' => 2, 'consumable' => 1]);
        $item = match ($kind) {
            'single' => $this->createSingle($demo, $demo->pick(array_keys(self::SINGLES)), $place, $condition, home: $home),
            'bulk' => $this->createBulk($demo, $demo->pick(array_keys(self::BULKS)), $place, null, $condition, $home),
            default => $this->createConsumable($demo, $place, $home),
        };

        // later parts lend items that lie on a shelf at their home and are not defective
        if ($place instanceof Location && $place === $home && $condition !== 'defekt') {
            $demo->tag(['single' => 'lendable', 'bulk' => 'lendable_bulk', 'consumable' => 'consumable'][$kind], $item);
        }

        if ($demo->chance(0.04)) {
            $demo->photo($item, $item->name);
        }

        // a third of the single pieces and consumables has the barcode of its packaging; equal
        // names get the same one, like the same product (no draw, the rest of the data stays as it was)
        if ($kind !== 'bulk' && $item->id % 3 === 0) {
            $item->ean = self::demoEan($item->name);
            Item::whereKey($item->id)->toBase()->update(['ean' => $item->ean]);
        }
    }

    /**
     * A valid EAN-13 made from a name (prefix 40, Germany).
     */
    private static function demoEan(string $name): string
    {
        $body = '40'.str_pad((string) (crc32($name) % 10_000_000_000), 10, '0', STR_PAD_LEFT);
        $sum = 0;
        foreach (array_reverse(str_split($body)) as $position => $digit) {
            $sum += (int) $digit * ($position % 2 === 0 ? 3 : 1);
        }

        return $body.((10 - $sum % 10) % 10);
    }

    /**
     * A single piece of a category, e.g. "Lautsprecher Yamaha DXR 12".
     *
     * @param  array<string, mixed>  $extra
     */
    private function createSingle(DemoContext $demo, string $category, Location|Item|null $place, string $condition = 'gut', array $extra = [], Location|Item|null|false $home = false): Item
    {
        [$kinds, $makers] = self::SINGLES[$category];
        $name = $demo->pick($kinds).' '.$demo->pick($makers).' '.$demo->pick(['', 'Pro ', 'Mini ', 'X', 'S']).$demo->int(1, 20);

        return $this->create($demo, [...$extra, 'name' => trim($name), 'kind' => 'single', 'category_id' => $this->categories[$category]->id], $condition, $place, $home);
    }

    /**
     * A bulk item of a category, e.g. "XLR-Kabel 5 m".
     */
    private function createBulk(DemoContext $demo, string $category, Location|Item|null $place, ?int $quantity = null, string $condition = 'gut', Location|Item|null|false $home = false): Item
    {
        [$names, $unit, $min, $max] = self::BULKS[$category];
        $name = $demo->pick($names).($category === 'Kabel' ? ' '.$demo->pick(self::LENGTHS) : '');

        return $this->create($demo, ['name' => $name, 'kind' => 'bulk', 'quantity' => $quantity ?? $demo->int($min, $max), 'unit' => $unit, 'category_id' => $this->categories[$category]->id], $condition, $place, $home);
    }

    /**
     * A consumable (unit "Rollen" or "Packungen").
     */
    private function createConsumable(DemoContext $demo, Location|Item|null $place, Location|Item|null|false $home = false): Item
    {
        [$names, $unit, $min, $max] = $demo->pick(self::CONSUMABLES);

        return $this->create($demo, ['name' => $demo->pick($names), 'kind' => 'bulk', 'quantity' => $demo->int($min, $max), 'unit' => $unit, 'category_id' => $this->categories['Verbrauch']->id], 'neu', $place, $home);
    }

    /**
     * Create an item through the action, so number and movement log are real.
     *
     * @param  array<string, mixed>  $data
     * @param  Location|Item|null|false  $home  false: the same as the place
     */
    private function create(DemoContext $demo, array $data, string $condition, Location|Item|null $place, Location|Item|null|false $home = false): Item
    {
        $this->created++;

        return $this->createItem->handle($demo->actor, $data, $this->conditions[$condition], $place, $home === false ? $place : $home);
    }

    /**
     * Most items have a printed label; one in ten has none yet ("Etikett fehlt"). Of the rest, one
     * in four bulk items and one in five compartments need no label ("Kein Etikett nötig", e.g.
     * cables in a crate). Written as query like the print itself, so neither audit nor updated_at
     * change.
     */
    private function markLabels(DemoContext $demo): void
    {
        $unlabeled = [];
        foreach (Item::orderBy('id')->pluck('id') as $id) {
            if ($demo->chance(0.1)) {
                $unlabeled[] = $id;
            }
        }

        Item::whereNotIn('id', $unlabeled)->toBase()->update(['label_printed_at' => $demo->today->subDays(3)]);
        Location::query()->toBase()->update(['label_printed_at' => $demo->today->subDays(3)]);

        $noLabel = [];
        foreach (Item::where('kind', ItemKind::Bulk)->whereNotIn('id', $unlabeled)->orderBy('id')->pluck('id') as $id) {
            if ($demo->chance(0.25)) {
                $noLabel[] = $id;
            }
        }
        Item::whereIn('id', $noLabel)->toBase()->update(['label_printed_at' => null, 'no_label' => true]);

        $noLabel = [];
        foreach (Location::where('type', LocationType::Compartment)->orderBy('id')->pluck('id') as $id) {
            if ($demo->chance(0.2)) {
                $noLabel[] = $id;
            }
        }
        Location::whereIn('id', $noLabel)->toBase()->update(['label_printed_at' => null, 'no_label' => true]);
    }
}
