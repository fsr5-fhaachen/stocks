<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The event moves into its own module (documentation/EVENTS.md): a responsible member, who
     * created it and an organizing team. The table itself stays where the loan module made it.
     */
    public function up(): void
    {
        Schema::table('events', function (Blueprint $table) {
            $table->foreignId('responsible_user_id')->nullable()->after('place')->constrained('users')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->after('responsible_user_id')->constrained('users')->nullOnDelete();
        });

        Schema::create('event_organizers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('event_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['event_id', 'user_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('event_organizers');
        Schema::table('events', function (Blueprint $table) {
            $table->dropConstrainedForeignId('created_by');
            $table->dropConstrainedForeignId('responsible_user_id');
        });
    }
};
