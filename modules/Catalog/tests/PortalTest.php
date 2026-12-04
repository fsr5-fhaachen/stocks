<?php

namespace Modules\Catalog\Tests;

use App\Support\Settings;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * Start page on "/", portals on and off, and the password of the council portal.
 */
class PortalTest extends CatalogTestCase
{
    public function test_guests_get_the_start_page_with_both_portals(): void
    {
        $this->get('/')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Catalog::Home', false)
            ->where('portals.0.open', true)
            ->where('portals.1.open', true));
    }

    public function test_logged_in_members_go_to_the_dashboard(): void
    {
        $this->actingAs($this->admin())->get('/')->assertRedirect('/dashboard');
    }

    public function test_without_the_module_guests_go_to_the_login(): void
    {
        $this->deactivateModule('catalog');

        $this->get('/')->assertRedirect('/login');
        $this->get('/verleih')->assertNotFound();
    }

    public function test_a_switched_off_portal_shows_that_it_is_closed(): void
    {
        app(Settings::class)->set(['catalog.public_enabled' => false]);

        $this->get('/verleih')->assertOk()->assertInertia(fn (Assert $page) => $page->component('Catalog::Closed', false));
        $this->get('/verleih/anfrage')->assertInertia(fn (Assert $page) => $page->component('Catalog::Closed', false));
        $this->post('/verleih/anfrage', $this->requestFields())->assertInertia(fn (Assert $page) => $page->component('Catalog::Closed', false));
    }

    public function test_the_council_portal_needs_the_password(): void
    {
        $this->get('/verleih/fsr')->assertRedirect('/verleih/fsr/zugang');
        $this->getJson('/verleih/fsr/frei?entry=1&from=2030-01-01&to=2030-01-02')->assertForbidden();

        $this->post('/verleih/fsr/zugang', ['password' => 'falsch'])->assertSessionHasErrors('password');
        $this->get('/verleih/fsr')->assertRedirect('/verleih/fsr/zugang');

        $this->post('/verleih/fsr/zugang', ['password' => self::PASSWORD])->assertRedirect('/verleih/fsr');
        $this->get('/verleih/fsr')->assertOk()->assertInertia(fn (Assert $page) => $page->component('Catalog::Index', false));
    }

    public function test_members_open_the_council_portal_without_the_password(): void
    {
        $this->actingAs($this->userWithPermissions('loans.view'))->get('/verleih/fsr')->assertOk();
    }

    public function test_the_unlock_ends_after_a_day_and_when_the_password_changes(): void
    {
        $this->unlockCouncils();
        $this->travel(23)->hours();
        $this->get('/verleih/fsr')->assertOk();
        $this->travel(2)->hours();
        $this->get('/verleih/fsr')->assertRedirect('/verleih/fsr/zugang');

        $this->unlockCouncils();
        app(Settings::class)->set(['catalog.councils_password' => Hash::make('neues-passwort')]);
        $this->get('/verleih/fsr')->assertRedirect('/verleih/fsr/zugang');
    }

    public function test_the_council_portal_stays_closed_without_a_password(): void
    {
        app(Settings::class)->set(['catalog.councils_password' => null]);

        $this->get('/verleih/fsr')->assertInertia(fn (Assert $page) => $page->component('Catalog::Closed', false));
    }

    public function test_settings_store_the_password_as_hash_and_need_it_for_the_council_portal(): void
    {
        $admin = $this->admin();
        app(Settings::class)->set(['catalog.councils_password' => null, 'catalog.councils_enabled' => false]);

        $fields = ['public_enabled' => true, 'councils_enabled' => true, 'intro' => 'Hallo', 'request_retention_days' => 30];
        $this->actingAs($admin)->put('/catalog/settings', $fields)->assertSessionHasErrors('password');
        $this->actingAs($admin)->put('/catalog/settings', [...$fields, 'password' => 'kurz123'])->assertSessionHasErrors('password');

        $this->actingAs($admin)->put('/catalog/settings', [...$fields, 'password' => 'sicher12'])->assertSessionHasNoErrors();
        $stored = app(Settings::class)->get('catalog.councils_password');
        $this->assertNotSame('sicher12', $stored);
        $this->assertTrue(Hash::check('sicher12', $stored));
        $this->assertTrue(app(Settings::class)->get('catalog.councils_enabled'));

        // the page never gets the hash
        $this->actingAs($admin)->get('/catalog/settings')->assertInertia(fn (Assert $page) => $page
            ->where('hasPassword', true)
            ->missing('settings.councils_password'));
    }

    public function test_the_dashboard_tile_switches_a_portal_with_the_permission_only(): void
    {
        $member = $this->userWithPermissions('catalog.requests');
        $this->actingAs($member)->getJson('/catalog/dashboard')->assertOk()->assertJsonPath('portals.0.open', true)->assertJsonPath('open_requests', 0);
        $this->actingAs($member)->put('/catalog/portals', ['portal' => 'public', 'enabled' => false])->assertForbidden();

        $this->actingAs($this->admin())->put('/catalog/portals', ['portal' => 'public', 'enabled' => false])->assertRedirect();
        $this->assertFalse(app(Settings::class)->get('catalog.public_enabled'));
    }
}
