<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Faculties ("Fachschaften", documentation/LOANS.md#fachschaftsräte-und-fachschaften): each one
 * belongs to exactly one council ("Fachschaftsrat"), a council can have several. A contact can
 * belong to one faculty; its council follows from it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('faculties', function (Blueprint $table) {
            $table->id();
            $table->string('name', 150);
            $table->foreignId('council_id')->constrained()->restrictOnDelete();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::table('contacts', function (Blueprint $table) {
            $table->foreignId('faculty_id')->nullable()->after('council_id')->constrained()->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('contacts', function (Blueprint $table) {
            $table->dropConstrainedForeignId('faculty_id');
        });
        Schema::dropIfExists('faculties');
    }
};
