<?php

namespace App\Support\Inventory;

use App\Models\Item;
use Closure;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Numbered names of equal pieces ("Rechner 1", "Rechner 2", …), used by duplicating
 * (App\Actions\Inventory\DuplicateItem) and by "Anzahl gleicher Stücke" of the guided capture.
 *
 * A name ends in a number when its last word is a number ("Rechner 3"); the rest is its stem. For
 * numbering, that number only counts as piece number when another active item has a number on
 * the same stem; otherwise it belongs to the name ("iPhone 12" → "iPhone 12 1", decision of
 * 01.12.2026, see stemOf()).
 * Numbers in use are those of active items with the same stem; retired items free their number.
 * Free numbers are filled from the smallest up, gaps first (decision of 01.12.2026). Runs that
 * number names hold a lock on the stem (locked()), so two at once never hand out the same number.
 */
class ItemNames
{
    /**
     * Longest name of an item, see ItemInput::rules().
     */
    public const MAX_LENGTH = 150;

    /**
     * Seconds a lock on a stem lasts at most, also when a surrounding transaction is rolled back
     * and the release after the commit never comes.
     */
    private const LOCK_SECONDS = 30;

    /**
     * Stems this process holds the lock of, until the commit; empty again after every run.
     *
     * @var array<string, true>
     */
    private static array $held = [];

    /**
     * Run a numbering with the stem of the name locked. Inside a transaction the lock stays until
     * the commit: before, other runs would not see the new names yet.
     *
     * @template T
     *
     * @param  Closure(): T  $run
     * @return T
     *
     * @throws ValidationException
     */
    public static function locked(string $name, Closure $run): mixed
    {
        // the first word: every stem the name may count on starts with it ("iPhone 12 1", "iPhone 12")
        $key = 'item-names:'.md5(mb_strtolower(preg_split('/\s+/u', trim($name))[0] ?? ''));
        // the same request already holds it (several items of one stem chosen in the list)
        if (isset(self::$held[$key])) {
            return $run();
        }

        $lock = Cache::lock($key, self::LOCK_SECONDS);
        try {
            $lock->block(self::LOCK_SECONDS / 2);
        } catch (LockTimeoutException) {
            throw ValidationException::withMessages(['name' => 'Gerade werden Gegenstände mit diesem Namen angelegt. Versuch es gleich noch einmal.']);
        }
        self::$held[$key] = true;
        $release = function () use ($key, $lock): void {
            unset(self::$held[$key]);
            $lock->release();
        };

        try {
            $result = $run();
        } catch (\Throwable $exception) {
            $release();

            throw $exception;
        }
        if (DB::transactionLevel() > 0) {
            DB::afterCommit($release);
            DB::afterRollBack($release);
        } else {
            $release();
        }

        return $result;
    }

    /**
     * Stem and number of a name: "Rechner 3" → ["Rechner", 3], "Rechner" → ["Rechner", null].
     *
     * @return array{0: string, 1: int|null}
     */
    public static function split(string $name): array
    {
        $name = trim($name);
        if (preg_match('/^(.*\S)\s+(\d{1,6})$/u', $name, $matches)) {
            return [$matches[1], (int) $matches[2]];
        }

        return [$name, null];
    }

    /**
     * Names for duplicating an item: the new name of the original (null if it keeps its name) and
     * one name per copy. An original without number takes the smallest free number itself
     * ("Rechner" → "Rechner 1"), the copies the next free ones.
     *
     * @return array{original: string|null, copies: list<string>}
     *
     * @throws ValidationException
     */
    public static function forDuplicates(Item $original, int $copies): array
    {
        [$stem, $number, $taken] = self::stemOf($original->name, $original->id);

        $rename = null;
        if ($number === null) {
            $number = self::free($taken, 1)[0];
            $rename = self::compose($stem, $number);
        }
        $taken[] = $number;

        return [
            'original' => $rename,
            'copies' => array_map(fn (int $free) => self::compose($stem, $free), self::free($taken, $copies)),
        ];
    }

    /**
     * Names for several new pieces of the guided capture: one piece keeps its name, more pieces
     * get the smallest free numbers of the stem.
     *
     * @return list<string>
     *
     * @throws ValidationException
     */
    public static function forPieces(string $name, int $count): array
    {
        if ($count <= 1) {
            return [trim($name)];
        }
        [$stem, , $taken] = self::stemOf($name);

        return array_map(fn (int $free) => self::compose($stem, $free), self::free($taken, $count));
    }

    /**
     * Stem, piece number and numbers in use for numbering a name. A number at the end without
     * siblings (no other active item numbered on that stem) is part of the name: model numbers
     * like "iPhone 12" or "Akku 18650" stay.
     *
     * @return array{0: string, 1: int|null, 2: list<int>}
     */
    private static function stemOf(string $name, ?int $except = null): array
    {
        [$stem, $number] = self::split($name);
        if ($number !== null) {
            $taken = self::takenNumbers($stem, $except);
            if ($taken !== []) {
                return [$stem, $number, $taken];
            }
            $stem = trim($name);
        }

        return [$stem, null, self::takenNumbers($stem, $except)];
    }

    /**
     * Numbers in use by active items with this stem.
     *
     * @return list<int>
     */
    private static function takenNumbers(string $stem, ?int $except = null): array
    {
        // "%" or "_" in the stem only widen the search, the exact check follows
        return Item::active()
            ->where('name', 'like', "{$stem} %")
            ->when($except, fn ($query) => $query->whereKeyNot($except))
            ->pluck('name')
            ->map(fn (string $name) => self::split($name))
            ->filter(fn (array $parts) => $parts[1] !== null && mb_strtolower($parts[0]) === mb_strtolower($stem))
            ->map(fn (array $parts) => $parts[1])
            ->unique()->values()->all();
    }

    /**
     * The smallest numbers from 1 up that are not taken.
     *
     * @param  list<int>  $taken
     * @return list<int>
     */
    private static function free(array $taken, int $count): array
    {
        $taken = array_flip($taken);
        $free = [];
        for ($number = 1; count($free) < $count; $number++) {
            if (! isset($taken[$number])) {
                $free[] = $number;
            }
        }

        return $free;
    }

    /**
     * @throws ValidationException
     */
    private static function compose(string $stem, int $number): string
    {
        $name = "{$stem} {$number}";
        if (mb_strlen($name) > self::MAX_LENGTH) {
            throw ValidationException::withMessages(['name' => 'Der Name ist zu lang, um ihn zu nummerieren.']);
        }

        return $name;
    }
}
