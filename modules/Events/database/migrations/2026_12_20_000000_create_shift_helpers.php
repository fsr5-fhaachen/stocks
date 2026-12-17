<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Signup to a shift plan (documentation/EVENTS.md#anmeldung): the link of the plan, helpers
     * without an account, their free times and their wishes per shift.
     */
    public function up(): void
    {
        Schema::table('shift_plans', function (Blueprint $table) {
            $table->text('intro')->nullable()->after('column_order');
            $table->boolean('link_enabled')->default(false)->after('intro');
            $table->unsignedInteger('link_version')->default(1)->after('link_enabled');
            $table->timestamp('signup_closes_at')->nullable()->after('link_version');
            // answer F8: co-workers see first name and initial, can be switched off
            $table->boolean('show_names')->default(true)->after('signup_closes_at');
            $table->timestamp('first_opened_at')->nullable()->after('show_names');
        });

        Schema::create('shift_helpers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shift_plan_id')->constrained()->cascadeOnDelete();
            $table->string('name', 150);
            // lower case, spaces joined: two helpers of a plan never have the same name (F18)
            $table->string('name_key', 150);
            $table->string('email', 254)->nullable();
            $table->string('department', 100)->nullable();
            $table->unsignedTinyInteger('max_shifts')->nullable();
            $table->string('note', 500)->nullable();
            $table->unsignedInteger('access_version')->default(1);
            $table->timestamp('privacy_accepted_at')->nullable();
            $table->timestamp('availability_saved_at')->nullable();
            $table->timestamp('preferences_saved_at')->nullable();
            $table->foreignId('added_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['shift_plan_id', 'name_key'], 'shift_helpers_name_unique');
            $table->index(['shift_plan_id', 'email'], 'shift_helpers_plan_email');
        });

        Schema::create('shift_availabilities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shift_helper_id')->constrained()->cascadeOnDelete();
            $table->foreignId('shift_plan_day_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('starts_minute');
            $table->unsignedSmallInteger('ends_minute');
            $table->index(['shift_helper_id', 'shift_plan_day_id'], 'shift_avail_helper_day');
        });

        Schema::create('shift_preferences', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shift_helper_id')->constrained()->cascadeOnDelete();
            $table->foreignId('shift_id')->constrained()->cascadeOnDelete();
            // -1 "Will gar nicht", 1 "Will ich haben"; "Normal" is not stored
            $table->tinyInteger('level');
            $table->timestamps();
            $table->unique(['shift_helper_id', 'shift_id'], 'shift_prefs_unique');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('shift_preferences');
        Schema::dropIfExists('shift_availabilities');
        Schema::dropIfExists('shift_helpers');
        Schema::table('shift_plans', function (Blueprint $table) {
            $table->dropColumn(['intro', 'link_enabled', 'link_version', 'signup_closes_at', 'show_names', 'first_opened_at']);
        });
    }
};
