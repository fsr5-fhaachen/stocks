<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Release of an item for the public page (module "catalog", documentation/CATALOG.md): shown in
 * the public loan portal and/or in the portal for councils ("Fachschaftsräte"). The columns are in
 * the core, because the item form, the capture and the item list are; they only show the switches
 * while the module is active. Existing items are not released.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('items', function (Blueprint $table) {
            $table->boolean('catalog_public')->default(false)->after('public_contents');
            $table->boolean('catalog_councils')->default(false)->after('catalog_public');
            $table->index(['catalog_public', 'catalog_councils'], 'items_catalog_index');
        });
    }

    public function down(): void
    {
        Schema::table('items', function (Blueprint $table) {
            $table->dropIndex('items_catalog_index');
            $table->dropColumn(['catalog_public', 'catalog_councils']);
        });
    }
};
