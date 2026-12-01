<?php

namespace Modules\Catalog\Tests;

use App\Models\Item;
use App\Support\Settings;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Hash;
use Modules\Loans\Tests\LoansTestCase;

/**
 * Base of the tests of the public page: loans and catalog are on, both portals online, the
 * council portal with the password "geheim123".
 */
abstract class CatalogTestCase extends LoansTestCase
{
    protected const PASSWORD = 'geheim123';

    protected function setUp(): void
    {
        parent::setUp();
        $this->activateModule('catalog');
        app(Settings::class)->set([
            'catalog.public_enabled' => true,
            'catalog.councils_enabled' => true,
            'catalog.councils_password' => Hash::make(self::PASSWORD),
        ]);
    }

    /**
     * An item released for the public portal (and the councils with $councils).
     */
    protected function released(array $attributes = [], bool $public = true, bool $councils = false): Item
    {
        return $this->item(['catalog_public' => $public, 'catalog_councils' => $councils, ...$attributes]);
    }

    /**
     * Valid fields of the request form of the public portal.
     *
     * @return array<string, mixed>
     */
    protected function requestFields(array $items = [], array $overrides = []): array
    {
        return [
            'name' => 'Gast Muster',
            'email' => 'gast@example.com',
            'phone' => '0176 123456',
            'purpose' => 'Sommerfest',
            'free_text' => null,
            'pickup_at' => now()->addDays(3)->setTime(10, 0)->toIso8601String(),
            'return_at' => now()->addDays(4)->setTime(10, 0)->toIso8601String(),
            'items' => $items,
            'privacy' => true,
            'is_external' => true,
            'website' => '',
            'started' => Crypt::encryptString((string) now()->subMinute()->getTimestamp()),
            ...$overrides,
        ];
    }

    /**
     * Unlock the council portal in this test's session.
     */
    protected function unlockCouncils(): void
    {
        $this->post('/verleih/fsr/zugang', ['password' => self::PASSWORD])->assertRedirect();
    }
}
