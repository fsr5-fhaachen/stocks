<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Components ("Bestandteile") checked at the issue and the return of a row
 * (documentation/LOANS.md#bestandteile). Single items and boxes: what of a component was missing
 * then (out of its quantity). Sets: what is missing in the sets that came back. Name and quantity
 * are kept, so documents stay readable when the list of the item changes.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('loan_component_checks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('loan_item_id')->constrained('loan_items')->cascadeOnDelete();
            $table->foreignId('item_component_id')->nullable()->constrained('item_components')->nullOnDelete();
            // issue or return (also the inspection)
            $table->string('phase', 10);
            $table->string('name', 100);
            $table->unsignedInteger('quantity');
            $table->unsignedInteger('missing')->default(0);
            // null: not ticked by anybody, booked as missing at the end
            $table->foreignId('checked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('checked_at')->nullable();
            $table->timestamps();

            // the generated name is too long for MySQL (64 characters)
            $table->unique(['loan_item_id', 'item_component_id', 'phase'], 'loan_component_checks_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('loan_component_checks');
    }
};
