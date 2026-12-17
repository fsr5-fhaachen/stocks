<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Shift plan of an event (documentation/EVENTS.md): chosen days with a time window, shifts as
     * wall-clock minutes of their day. Helpers, wishes and assignments follow in later steps.
     */
    public function up(): void
    {
        Schema::create('shift_plans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('event_id')->unique()->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('slot_minutes')->default(30);
            $table->json('column_order')->nullable();
            $table->timestamps();
        });

        Schema::create('shift_plan_days', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shift_plan_id')->constrained()->cascadeOnDelete();
            $table->date('date');
            $table->unsignedSmallInteger('starts_minute')->default(480);
            $table->unsignedSmallInteger('ends_minute')->default(1440);
            $table->timestamps();
            $table->unique(['shift_plan_id', 'date'], 'shift_plan_days_unique');
        });

        Schema::create('shifts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shift_plan_id')->constrained()->cascadeOnDelete();
            $table->foreignId('shift_plan_day_id')->constrained()->cascadeOnDelete();
            $table->string('name', 100);
            $table->string('description', 300)->nullable();
            $table->string('place', 150)->nullable();
            $table->unsignedSmallInteger('starts_minute');
            $table->unsignedSmallInteger('ends_minute');
            $table->unsignedTinyInteger('capacity')->default(1);
            $table->unsignedTinyInteger('optional_capacity')->default(0);
            $table->boolean('is_floater')->default(false);
            // +1 whenever time, day or place change (calendar files of helpers, later step)
            $table->unsignedInteger('sequence')->default(0);
            $table->timestamp('times_changed_at')->nullable();
            $table->timestamps();
            $table->index(['shift_plan_day_id', 'starts_minute'], 'shifts_day_start');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('shifts');
        Schema::dropIfExists('shift_plan_days');
        Schema::dropIfExists('shift_plans');
    }
};
