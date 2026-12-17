<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

return new class extends Migration
{
    /**
     * The shift plan has its own permission (answer F4). On an existing instance every role that
     * may change all events gets it, so nobody loses anything; new instances take it from the start
     * roles of module.json.
     */
    public function up(): void
    {
        if (! Schema::hasTable('roles') || ! DB::table('roles')->exists()) {
            return;
        }
        Permission::findOrCreate('events.shifts.manage', 'web');
        foreach (Role::with('permissions')->get() as $role) {
            if ($role->permissions->contains('name', 'events.manage')) {
                $role->givePermissionTo('events.shifts.manage');
            }
        }
    }

    /**
     * The permission stays; stocks:sync would add it again anyway.
     */
    public function down(): void {}
};
