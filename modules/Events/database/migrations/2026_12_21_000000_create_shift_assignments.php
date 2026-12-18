<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Step 4 of the shift plan: who works which shift (drawn or set by hand), the draw and publishing
 * (documentation/EVENTS.md#einteilen).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('shift_plans', function (Blueprint $table) {
            $table->unsignedTinyInteger('max_shifts_per_day')->default(3)->after('first_opened_at');
            $table->unsignedInteger('assignment_seed')->nullable()->after('max_shifts_per_day');
            $table->json('assignment_options')->nullable()->after('assignment_seed');
            $table->timestamp('assigned_at')->nullable()->after('assignment_options');
            $table->timestamp('published_at')->nullable()->after('assigned_at');
            $table->foreignId('published_by')->nullable()->after('published_at')->constrained('users')->nullOnDelete();
        });

        Schema::table('shift_helpers', function (Blueprint $table) {
            $table->timestamp('published_mail_at')->nullable()->after('preferences_saved_at');
            $table->boolean('changed_after_assignment')->default(false)->after('published_mail_at');
        });

        Schema::create('shift_assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shift_id')->constrained()->cascadeOnDelete();
            $table->foreignId('shift_helper_id')->constrained()->cascadeOnDelete();
            $table->string('source', 10);
            $table->foreignId('assigned_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['shift_id', 'shift_helper_id'], 'shift_assign_unique');
            $table->index('shift_helper_id', 'shift_assign_helper');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shift_assignments');
        Schema::table('shift_helpers', function (Blueprint $table) {
            $table->dropColumn(['published_mail_at', 'changed_after_assignment']);
        });
        Schema::table('shift_plans', function (Blueprint $table) {
            $table->dropConstrainedForeignId('published_by');
            $table->dropColumn(['max_shifts_per_day', 'assignment_seed', 'assignment_options', 'assigned_at', 'published_at']);
        });
    }
};
