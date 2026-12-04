<?php

namespace Modules\Catalog\Support;

use Illuminate\Support\Facades\DB;

/**
 * Numbers of requests: "A-2026-0001", a counter per year in the table of the item numbers.
 */
class RequestNumbers
{
    /**
     * Prefix of the numbers ("Anfrage").
     *
     * @var string
     */
    public const PREFIX = 'A';

    /**
     * Take the next number. Must run inside a transaction, the counter row stays locked until the
     * transaction ends.
     */
    public function next(): string
    {
        $prefix = self::PREFIX.'-'.now()->year;

        $value = DB::table('number_sequences')->where('prefix', $prefix)->lockForUpdate()->value('next_value');
        if ($value === null) {
            $value = 1;
            DB::table('number_sequences')->insert(['prefix' => $prefix, 'next_value' => 2]);
        } else {
            DB::table('number_sequences')->where('prefix', $prefix)->update(['next_value' => $value + 1]);
        }

        return $prefix.'-'.str_pad((string) $value, 4, '0', STR_PAD_LEFT);
    }
}
