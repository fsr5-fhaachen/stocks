<?php

namespace Modules\Events\Support;

use App\Models\Role;
use App\Support\Modules\ModuleRegistry;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;

/**
 * Takes the events over from the loan module on an existing instance. Runs in a migration, so
 * "php artisan migrate" before "stocks:sync" brings everything in line; safe to run again.
 *
 * - The module is switched on wherever the loan module is on (the loan module requires it now),
 *   also when "stocks:sync" already created its row switched off.
 * - Roles keep what they could do: "loans.view" sees events, "loans.manage" creates and changes
 *   all of them as before.
 * - The audit log stores the class name: old entries get the new one.
 */
class EventTakeover
{
    /**
     * Class name of the event before the move.
     */
    public const OLD_CLASS = 'Modules\\Loans\\Models\\Event';

    /**
     * Class name of the event in this module.
     */
    public const NEW_CLASS = 'Modules\\Events\\Models\\Event';

    public function run(): void
    {
        $this->switchOn();
        $this->takeOverPermissions();
        DB::table('audits')->where('auditable_type', self::OLD_CLASS)->update(['auditable_type' => self::NEW_CLASS]);
    }

    /**
     * Give the audit entries their old class name back.
     */
    public function revertAudits(): void
    {
        DB::table('audits')->where('auditable_type', self::NEW_CLASS)->update(['auditable_type' => self::OLD_CLASS]);
    }

    private function switchOn(): void
    {
        if (! DB::table('modules')->where('key', 'loans')->where('active', true)->exists()) {
            return;
        }
        DB::table('modules')->updateOrInsert(['key' => 'events'], ['active' => true, 'updated_at' => now()]);
        DB::table('modules')->where('key', 'events')->whereNull('created_at')->update(['created_at' => now()]);
        app(ModuleRegistry::class)->flush();
    }

    private function takeOverPermissions(): void
    {
        if (! Schema::hasTable('roles') || ! DB::table('roles')->exists()) {
            return;
        }
        $map = ['loans.view' => ['events.view'], 'loans.manage' => ['events.create', 'events.manage']];
        foreach (array_merge(...array_values($map)) as $name) {
            Permission::findOrCreate($name, 'web');
        }
        foreach (Role::with('permissions')->get() as $role) {
            foreach ($map as $old => $new) {
                if ($role->permissions->contains('name', $old)) {
                    $role->givePermissionTo($new);
                }
            }
        }
    }
}
