<?php

namespace App\Actions\Inventory;

use App\Enums\ItemKind;
use App\Models\Item;
use App\Models\ItemCondition;
use App\Models\Location;
use App\Models\User;
use App\Support\Inventory\ItemNames;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Create several equal single pieces at once (guided capture, "Anzahl gleicher Stücke"): each
 * gets its own number, the numbers follow each other. With $numberNames the names are numbered
 * with the free numbers of the name ("Funkgerät 1", "Funkgerät 2", see ItemNames). The photos are uploaded once and copied to
 * the other pieces. All or nothing: if one piece fails, none is created.
 */
class CreateItems
{
    /**
     * Most pieces in one go.
     */
    public const MAX_COUNT = 50;

    public function __construct(private readonly CreateItem $createItem) {}

    /**
     * @param  array<string, mixed>  $data  fields of the item, see CreateItem
     * @param  list<UploadedFile>  $photos
     * @param  array<int, array<string, string|null>|null>  $photoSources  origin of photos from product databases, by the keys of $photos
     * @param  bool  $numberNames  number the names of several pieces
     * @return list<Item> the new items in the order of their numbers
     *
     * @throws ValidationException
     */
    public function handle(User $actor, array $data, ItemCondition $condition, Location|Item|null $place, Location|Item|null $home, array $photos, int $count, array $photoSources = [], bool $numberNames = false): array
    {
        if ($count < 1 || $count > self::MAX_COUNT) {
            throw ValidationException::withMessages(['count' => 'Es gehen 1 bis '.self::MAX_COUNT.' Stück auf einmal.']);
        }
        if ($count > 1 && ($data['kind'] ?? null) !== ItemKind::Single->value) {
            throw ValidationException::withMessages(['count' => 'Mehrere gleiche Stücke gibt es nur bei Einzelstücken. Für eine Menge wähle „Menge“ und gib die Anzahl dort an.']);
        }

        $run = fn () => DB::transaction(function () use ($actor, $data, $condition, $place, $home, $photos, $count, $photoSources, $numberNames) {
            $names = $numberNames && $count > 1 ? ItemNames::forPieces($data['name'], $count) : array_fill(0, $count, $data['name']);
            $first = $this->createItem->handle($actor, [...$data, 'name' => $names[0]], $condition, $place, $home, $photos, null, $photoSources);
            $items = [$first];

            for ($piece = 2; $piece <= $count; $piece++) {
                $item = $this->createItem->handle($actor, [...$data, 'name' => $names[$piece - 1]], $condition, $place, $home);
                foreach ($first->photos()->orderBy('sort')->get() as $photo) {
                    if ($photo->copyTo($item) === null) {
                        throw ValidationException::withMessages(['photos' => 'Die Fotos konnten nicht für alle Stücke gespeichert werden, der Speicher ist gerade nicht erreichbar. Versuch es später noch einmal.']);
                    }
                }
                $items[] = $item;
            }

            return $items;
        });

        // numbered names: the stem stays locked until the pieces are committed (ItemNames::locked)
        return $numberNames && $count > 1 ? ItemNames::locked($data['name'], $run) : $run();
    }
}
