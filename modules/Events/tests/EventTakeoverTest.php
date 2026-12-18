<?php

namespace Modules\Events\Tests;

use App\Models\Module;
use App\Models\Role;
use App\Support\Modules\ModuleRegistry;
use Illuminate\Support\Facades\DB;
use Modules\Events\Support\EventTakeover;
use Tests\TestCase;

/**
 * Taking the events over from the loan module on an existing instance (migration
 * 2026_12_18_000001_take_over_events).
 */
class EventTakeoverTest extends TestCase
{
    public function test_an_instance_with_loans_gets_the_event_module_with_the_same_rights(): void
    {
        Module::where('key', 'events')->update(['active' => false]);
        Module::where('key', 'loans')->update(['active' => true]);
        $role = Role::create(['name' => 'Helfer', 'guard_name' => 'web']);
        $role->givePermissionTo('loans.view', 'loans.manage');
        $viewer = Role::create(['name' => 'Gast', 'guard_name' => 'web']);
        $viewer->givePermissionTo('loans.view');
        DB::table('audits')->insert(['auditable_type' => EventTakeover::OLD_CLASS, 'auditable_id' => 1, 'event' => 'created', 'old_values' => '[]', 'new_values' => '[]', 'created_at' => now(), 'updated_at' => now()]);

        app(EventTakeover::class)->run();

        $this->assertTrue(app(ModuleRegistry::class)->isActive('events'));
        $this->assertTrue($role->fresh()->hasPermissionTo('events.create'));
        $this->assertTrue($role->fresh()->hasPermissionTo('events.manage'));
        $this->assertTrue($viewer->fresh()->hasPermissionTo('events.view'));
        $this->assertFalse($viewer->fresh()->hasPermissionTo('events.create'));
        $this->assertSame(EventTakeover::NEW_CLASS, DB::table('audits')->value('auditable_type'));

        app(EventTakeover::class)->revertAudits();
        $this->assertSame(EventTakeover::OLD_CLASS, DB::table('audits')->value('auditable_type'));
    }

    public function test_an_instance_without_loans_keeps_the_event_module_off(): void
    {
        Module::where('key', 'loans')->update(['active' => false]);
        Module::where('key', 'events')->update(['active' => false]);

        app(EventTakeover::class)->run();

        app(ModuleRegistry::class)->flush();
        $this->assertFalse(app(ModuleRegistry::class)->isActive('events'));
    }
}
