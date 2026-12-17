<?php

use Illuminate\Database\Migrations\Migration;
use Modules\Events\Support\EventTakeover;

return new class extends Migration
{
    /**
     * Existing instances: the events of the loan module now belong to this module (switched on
     * where the loan module is on, permissions taken over, audit log kept readable).
     */
    public function up(): void
    {
        app(EventTakeover::class)->run();
    }

    /**
     * Reverse the migrations: only the audit log goes back, permissions and the switch stay.
     */
    public function down(): void
    {
        app(EventTakeover::class)->revertAudits();
    }
};
